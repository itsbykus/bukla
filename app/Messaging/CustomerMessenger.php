<?php

namespace App\Messaging;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\Limit;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\WhatsAppError;
use App\WhatsApp\WhatsAppGateway;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every message to a customer goes through here (spec §9, §16). Channel rule, in order:
 *   1. the tenant's own number (connected, template approved by Meta);
 *   2. the platform's number on plans with PlatformWhatsappFallback, under the monthly limit;
 *   3. e-mail, when the customer gave one;
 *   4. none (recorded, so the panel can show it).
 * A send error that means the tenant's number is gone marks the connection broken and moves on
 * to the next channel in the same run. The row is written first: its dedupe_key stops a repeat.
 */
final class CustomerMessenger
{
    private const CHANNELS = ['tenant', 'platform', 'email'];

    public function __construct(
        private readonly WhatsAppGateway $gateway,
        private readonly Entitlements $entitlements,
        private readonly CurrentTenant $current,
    ) {}

    /** Queues the message after the surrounding transaction commits (triggers use this). */
    public static function dispatch(MessageKind $kind, Customer $customer, array $params, ?Appointment $appointment = null, ?Order $order = null, ?string $dedupeKey = null): void
    {
        SendCustomerMessage::dispatch((string) $customer->tenant_id, $kind->value, $customer->id, array_values($params), $appointment?->id, $order?->id, $dedupeKey)
            ->afterCommit();
    }

    /** @param list<string> $params template parameters, in order */
    public function send(MessageKind $kind, Customer $customer, array $params, ?Appointment $appointment = null, ?Order $order = null, ?string $dedupeKey = null): ?CustomerMessage
    {
        $tenant = Tenant::query()->findOrFail($this->current->id());
        $message = $this->claim($kind, $customer, $appointment, $order, $dedupeKey);
        if ($message === null) {
            return null; // already sent (or being sent) under this key
        }

        try {
            foreach (self::CHANNELS as $channel) {
                $result = match ($channel) {
                    'tenant' => $this->viaTenant($tenant, $kind, $customer, $params, $message),
                    'platform' => $this->viaPlatform($tenant, $kind, $customer, $params, $message),
                    'email' => $this->viaEmail($tenant, $kind, $customer, $params, $message),
                };
                if ($result) {
                    return $message;
                }
            }
        } catch (Throwable $e) {
            $message->delete(); // free the dedupe key, so the job's retry can send it

            throw $e;
        }

        $message->update(['channel' => 'none', 'status' => 'failed', 'error' => 'no_channel']);

        return $message;
    }

    private function claim(MessageKind $kind, Customer $customer, ?Appointment $appointment, ?Order $order, ?string $dedupeKey): ?CustomerMessage
    {
        try {
            return DB::transaction(fn () => CustomerMessage::create([
                'customer_id' => $customer->id, 'appointment_id' => $appointment?->id, 'order_id' => $order?->id,
                'kind' => $kind, 'channel' => 'none', 'status' => 'queued', 'dedupe_key' => $dedupeKey,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function viaTenant(Tenant $tenant, MessageKind $kind, Customer $customer, array $params, CustomerMessage $message): bool
    {
        if (! $tenant->whatsappReady($kind->template())) {
            return false;
        }
        $connection = WhatsAppConnection::query()->firstOrFail();

        try {
            $id = $this->gateway->sendTemplate($connection->phone_number_id, (string) $connection->access_token, $customer->phone, $kind->template(), $tenant->locale, $params);
        } catch (WhatsAppError $e) {
            if ($e->templateMissing()) {
                return false; // try the next channel
            }
            if (! $e->disconnects()) {
                return $this->failed($message, 'tenant', $e);
            }
            $connection->update(['status' => 'disconnected', 'last_error' => "meta:{$e->metaCode}", 'disconnected_at' => now()]);

            return false; // try the next channel
        }

        return $this->sent($message, 'tenant', $id);
    }

    private function viaPlatform(Tenant $tenant, MessageKind $kind, Customer $customer, array $params, CustomerMessage $message): bool
    {
        if (! $this->entitlements->can($tenant, Feature::PlatformWhatsappFallback) || ! $this->reservePlatform($tenant, $message)) {
            return false;
        }

        try {
            $id = $this->gateway->sendTemplate((string) config('whatsapp.platform.phone_number_id'), (string) config('whatsapp.platform.token'),
                $customer->phone, $kind->template(), $tenant->locale, $params);
        } catch (WhatsAppError $e) {
            if ($e->disconnects() || $e->templateMissing()) {
                report($e); // our own number or its template is in trouble: the customer still gets an e-mail
                $message->update(['channel' => 'none', 'status' => 'queued']);

                return false;
            }

            return $this->failed($message, 'platform', $e);
        }

        return $this->sent($message, 'platform', $id);
    }

    /** Counts and takes a place under the monthly limit with the tenant row locked: two sends cannot both take the last one. */
    private function reservePlatform(Tenant $tenant, CustomerMessage $message): bool
    {
        return DB::transaction(function () use ($tenant, $message) {
            Tenant::query()->lockForUpdate()->find($tenant->id);
            $limit = $this->entitlements->limit($tenant, Limit::PlatformWhatsappMessages);
            if ($limit !== null && CustomerMessage::platformCountThisMonth($tenant) >= $limit) {
                return false;
            }
            $message->update(['channel' => 'platform']);

            return true;
        });
    }

    private function viaEmail(Tenant $tenant, MessageKind $kind, Customer $customer, array $params, CustomerMessage $message): bool
    {
        // The file link already has its own e-mail (DigitalDelivery); never a second one.
        if (blank($customer->email) || $kind === MessageKind::Digital) {
            return false;
        }

        Mail::to($customer->email)->locale($tenant->locale)->send(new CustomerMessageMail(
            __("whatsapp.subjects.{$kind->value}", [], $tenant->locale),
            self::render($kind, $params, $tenant->locale),
            $tenant->name,
        ));

        return $this->sent($message, 'email', null);
    }

    /** The template text with its {{n}} variables filled in (the e-mail fallback and the panel preview). */
    public static function render(MessageKind $kind, array $params, string $locale): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => (string) ($params[(int) $m[1] - 1] ?? ''), __("whatsapp.templates.{$kind->value}", [], $locale));
    }

    private function sent(CustomerMessage $message, string $channel, ?string $providerId): bool
    {
        $message->update(['channel' => $channel, 'status' => 'sent', 'provider_message_id' => $providerId, 'sent_at' => now()]);

        return true;
    }

    private function failed(CustomerMessage $message, string $channel, WhatsAppError $e): bool
    {
        $message->update(['channel' => $channel, 'status' => 'failed', 'error' => mb_substr("meta:{$e->metaCode} {$e->getMessage()}", 0, 250)]);

        return true; // stop here: the number works, this message did not (e.g. not on WhatsApp)
    }
}
