<?php

namespace App\Customers\Privacy;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\CustomerPackage;
use App\Models\Order;
use App\Support\Money;

/**
 * What a tenant holds about one customer (KVKK m.11 access right), for the "Randevularım"
 * download. Runs in the tenant's context, so only that tenant's records come back. Note texts
 * are left out (the tenant's professional notes; ask the tenant): only their count is given.
 */
final class ExportCustomerData
{
    /** @return array<string, mixed> */
    public function handle(Customer $customer): array
    {
        $tenant = $customer->tenant;
        $local = fn ($at) => $at?->setTimezone($tenant->timezone)->format('Y-m-d H:i');

        return [
            'business' => $tenant->name,
            'customer' => [
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'created_at' => $local($customer->created_at),
            ],
            'appointments' => Appointment::query()->where('customer_id', $customer->id)->with('offer', 'staffMember')->orderBy('starts_at')->get()
                ->map(fn (Appointment $a) => [
                    'starts_at' => $local($a->starts_at),
                    'service' => $a->offer->name,
                    'staff' => $a->staffMember?->name,
                    'status' => __("appointments.statuses.{$a->status->value}", [], $tenant->locale),
                ])->all(),
            'orders' => Order::query()->where('customer_id', $customer->id)->with('offer')->orderBy('created_at')->get()
                ->map(fn (Order $o) => [
                    'paid_at' => $local($o->paid_at),
                    'offer' => $o->offer->name,
                    'amount' => Money::of($o->amount_minor, $o->currency)->format($tenant->locale),
                    'status' => __("earnings.statuses.{$o->status->value}", [], $tenant->locale),
                    'refunded' => Money::of($o->refunded_minor, $o->currency)->format($tenant->locale),
                ])->all(),
            'packages' => CustomerPackage::query()->where('customer_id', $customer->id)->with('offer')->orderBy('id')->get()
                ->map(fn (CustomerPackage $p) => [
                    'offer' => $p->offer->name,
                    'sessions_total' => $p->sessions_total,
                    'sessions_used' => $p->sessions_used,
                    'starts_at' => $local($p->starts_at),
                    'expires_at' => $local($p->expires_at),
                ])->all(),
            'messages' => CustomerMessage::query()->where('customer_id', $customer->id)->orderBy('id')->get()
                ->map(fn (CustomerMessage $m) => ['kind' => __("whatsapp.subjects.{$m->kind->value}", [], $tenant->locale), 'sent_at' => $local($m->sent_at)])->all(),
            'notes_count' => $customer->notes()->count(),
            'notes_hint' => __('kvkk.export.notes_hint', [], $tenant->locale),
        ];
    }
}
