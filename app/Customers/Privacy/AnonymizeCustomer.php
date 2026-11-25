<?php

namespace App\Customers\Privacy;

use App\Audit\AuditLogger;
use App\Enums\AppointmentStatus;
use App\Models\AiConversation;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerPackage;
use App\Models\DataRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Erasure (spec §14): the customer stops being identifiable; amounts, orders and the ledger stay
 * for the legal retention period, with the order's consent copy and IP (proof of the agreement). Refused while something is still owed to the customer.
 * Runs in the tenant's context. Settles an open erasure request of the customer.
 */
final class AnonymizeCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Customer $customer, ?User $by): void
    {
        DB::transaction(function () use ($customer, $by) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $this->refuseOpenItems($customer);
            // The booking assistant keeps its conversation by phone (Faz 10): it goes with the customer.
            AiConversation::query()->where('phone', $customer->phone)->delete();

            $customer->forceFill(['name' => __('kvkk.erased_name'), 'phone' => "silindi-{$customer->id}", 'email' => null])->save();
            Appointment::query()->where('customer_id', $customer->id)->update(['booked_name' => null, 'notes' => null]);
            $customer->notes()->delete();
            $customer->messages()->delete();
            // The panel bell names the customer ("Zeynep Kaya, Saç kesimi…"). notifications has no RLS: match the tenant too.
            DB::table('notifications')->where('data->tenant_id', $customer->tenant_id)->where('data->customer_id', $customer->id)->delete();

            DataRequest::query()->where('customer_id', $customer->id)->where('status', 'open')
                ->update(['status' => 'done', 'resolved_at' => now(), 'resolved_by' => $by?->id]);
            $this->audit->log('customer.erased', $customer);
        });
    }

    private function refuseOpenItems(Customer $customer): void
    {
        $reasons = [];
        if (Appointment::query()->where('customer_id', $customer->id)->where('starts_at', '>', now())
            ->whereIn('status', [AppointmentStatus::Confirmed, AppointmentStatus::PendingPayment])->exists()) {
            $reasons[] = 'future_appointments';
        }
        // Sessions left on a package or membership month that has not expired (null total = unlimited).
        if (CustomerPackage::query()->where('customer_id', $customer->id)->where('expires_at', '>', now())
            ->where(fn ($q) => $q->whereNull('sessions_total')->orWhereColumn('sessions_used', '<', 'sessions_total'))->exists()) {
            $reasons[] = 'active_package';
        }

        if ($reasons !== []) {
            throw new CustomerHasOpenItems($reasons);
        }
    }
}
