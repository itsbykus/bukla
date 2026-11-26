<?php

namespace App\WhatsApp;

use App\Assistant\ReceiveCustomerMessage;
use App\Models\CustomerMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use App\Tenancy\TenantScope;

/**
 * Meta's webhook events (already signature-checked). Webhooks arrive without a tenant, so each
 * look-up runs with RLS bypassed and reads only ids; the change itself happens inside that
 * tenant. Message statuses are found by the provider's message id (platform-number messages
 * belong to tenants too); account and template events by the WABA id. Unknown ids are ignored.
 */
final class HandleWebhook
{
    private const DISCONNECT_EVENTS = ['PARTNER_REMOVED', 'ACCOUNT_DELETED', 'DISABLED_UPDATE'];

    /** A status only moves forward; failed can only replace a message not yet delivered. */
    private const RANK = ['queued' => 0, 'sent' => 1, 'failed' => 1, 'delivered' => 2, 'read' => 3];

    public function __construct(private readonly CurrentTenant $current) {}

    public function handle(array $payload): void
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            $wabaId = (string) ($entry['id'] ?? '');
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                match ($change['field'] ?? null) {
                    'messages' => $this->messages($wabaId, $value),
                    'account_update' => in_array($value['event'] ?? null, self::DISCONNECT_EVENTS, true)
                        ? $this->onConnection($wabaId, fn (WhatsAppConnection $c) => $c->update([
                            'status' => 'disconnected', 'last_error' => (string) $value['event'], 'disconnected_at' => now(),
                        ])) : null,
                    // Each language's copy has its own status; without a language the event is about the tenant's current one.
                    'message_template_status_update' => isset($value['message_template_name'], $value['event'])
                        ? $this->onConnection($wabaId, fn (WhatsAppConnection $c, Tenant $tenant) => $c->update(['templates' => [
                            WhatsAppConnection::templateKey((string) $value['message_template_name'], (string) ($value['message_template_language'] ?? $tenant->locale)) => (string) $value['event'],
                        ] + ($c->templates ?? [])])) : null,
                    default => null,
                };
            }
        }
    }

    /** The "messages" field: delivery statuses of what we sent, and customers writing in (Faz 10). */
    private function messages(string $wabaId, array $value): void
    {
        $this->statuses((array) ($value['statuses'] ?? []));
        $this->inbound($wabaId, (array) ($value['messages'] ?? []), $value['metadata']['phone_number_id'] ?? null);
    }

    /** Customers writing to a tenant's own number (Faz 10): the booking assistant, where it is on. */
    /** $phoneNumberId: the number written to; another number of the same business account is not ours to answer. */
    private function inbound(string $wabaId, array $messages, mixed $phoneNumberId): void
    {
        foreach ($messages as $message) {
            if (! isset($message['from'], $message['id'])) {
                continue;
            }
            $type = (string) ($message['type'] ?? '');
            $text = match (true) {
                $type === 'text' => (string) ($message['text']['body'] ?? ''),
                // Seen but not readable: the model asks for a written message, with the conversation in view.
                in_array($type, ['image', 'video', 'audio', 'document', 'sticker', 'location', 'contacts'], true) => "[{$type}]",
                default => null, // reactions, system and unsupported messages are not something to answer
            };
            if ($text === null || $text === '') {
                continue;
            }
            $this->onConnection($wabaId, function (WhatsAppConnection $c, Tenant $tenant) use ($message, $text, $phoneNumberId) {
                if ($phoneNumberId === null || (string) $phoneNumberId === $c->phone_number_id) {
                    app(ReceiveCustomerMessage::class)->handle($c, $tenant, (string) $message['from'], (string) $message['id'], $text);
                }
            });
        }
    }

    private function statuses(array $statuses): void
    {
        foreach ($statuses as $status) {
            $new = (string) ($status['status'] ?? '');
            $row = isset($status['id'], self::RANK[$new]) ? Rls::bypass(fn () => CustomerMessage::query()->withoutGlobalScope(TenantScope::class)
                ->where('provider_message_id', (string) $status['id'])->first(['id', 'tenant_id'])) : null;
            $tenant = $row ? Tenant::query()->find($row->tenant_id) : null;
            if ($tenant === null) {
                continue;
            }

            $this->current->run($tenant, function () use ($row, $new, $status) {
                $message = CustomerMessage::query()->lockForUpdate()->find($row->id);
                $old = $message->status;
                $forward = $new === 'failed' ? in_array($old, ['queued', 'sent'], true) : self::RANK[$new] > self::RANK[$old];
                if ($forward) {
                    $message->update(array_filter([
                        'status' => $new,
                        'error' => $new === 'failed' ? mb_substr('meta:'.($status['errors'][0]['code'] ?? '?').' '.($status['errors'][0]['title'] ?? ''), 0, 250) : null,
                    ]));
                }
            });
        }
    }

    private function onConnection(string $wabaId, callable $change): void
    {
        $row = $wabaId === '' ? null : Rls::bypass(fn () => WhatsAppConnection::query()->withoutGlobalScope(TenantScope::class)
            ->where('waba_id', $wabaId)->first(['id', 'tenant_id']));
        $tenant = $row ? Tenant::query()->find($row->tenant_id) : null;
        if ($tenant === null) {
            return;
        }

        $this->current->run($tenant, fn () => $change(WhatsAppConnection::query()->findOrFail($row->id), $tenant));
    }
}
