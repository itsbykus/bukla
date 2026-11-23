<?php

namespace App\Messaging;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** One customer message. Carries ids only and works inside its tenant (a queued job starts without one). */
final class SendCustomerMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param list<string> $params */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $kind,
        public readonly int $customerId,
        public readonly array $params,
        public readonly ?int $appointmentId,
        public readonly ?string $orderId,
        public readonly ?string $dedupeKey,
    ) {}

    public function handle(CustomerMessenger $messenger, CurrentTenant $current): void
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $current->run($tenant, function () use ($messenger) {
            $customer = Customer::query()->find($this->customerId);
            if ($customer === null) {
                return;
            }
            $messenger->send(
                MessageKind::from($this->kind),
                $customer,
                $this->params,
                $this->appointmentId ? Appointment::query()->find($this->appointmentId) : null,
                $this->orderId ? Order::query()->find($this->orderId) : null,
                $this->dedupeKey,
            );
        });
    }
}
