<?php

namespace App\WhatsApp;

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
                    'messages' => $this->statuses((array) ($value['statuses'] ?? [])),
                    'account_update' => in_array($value['event'] ?? null, self::DISCONNECT_EVENTS, true)
                        ? $this->onConnection($wabaId, fn (WhatsAppConnection $c) => $c->update([
                            'status' => 'disconnected', 'last_error' => (string) $value['event'], 'disconnected_at' => now(),
                        ])) : null,
                    // Statuses are kept for the tenant's language only: an event for a copy in another language is not ours.
                    'message_template_status_update' => isset($value['message_template_name'], $value['event'])
                        ? $this->onConnection($wabaId, fn (WhatsAppConnection $c, Tenant $tenant) => isset($value['message_template_language']) && $value['message_template_language'] !== $tenant->locale
                            ? null
                            : $c->update(['templates' => [(string) $value['message_template_name'] => (string) $value['event']] + ($c->templates ?? [])])) : null,
                    default => null,
                };
            }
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
