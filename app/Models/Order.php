<?php

namespace App\Models;

use App\Accounting\RecordOrderEntries;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Support\Money;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

/** One paid offer (no basket). Amounts in minor units; amount = commission + to_tenant. */
class Order extends Model
{
    use BelongsToTenant, HasFactory, HasUlids;

    protected static function booted(): void
    {
        // Every path that pays an order (return, webhook, reconcile) books it once (Faz 6 ön muhasebe).
        static::updated(function (Order $order) {
            if ($order->wasChanged('status') && $order->status === OrderStatus::Paid && $order->getOriginal('status') !== OrderStatus::PartiallyRefunded) {
                app(RecordOrderEntries::class)->paid($order);
                Invoice::forPaidOrder($order); // e-arşiv in the tenant's name, when connected (Faz 10)
            }
        });
    }

    protected $fillable = [
        'offer_id', 'appointment_id', 'customer_id', 'status', 'amount_minor', 'total_minor', 'currency',
        'commission_bps', 'commission_minor', 'to_tenant_minor', 'provider_fee_minor', 'refunded_minor',
        'provider', 'provider_token', 'provider_payment_id', 'provider_transaction_id',
        'payout_status', 'payout_approved_at', 'consent_version', 'consent_text', 'consented_at', 'consent_ip',
        'paid_at', 'failure_reason', 'refund_due_minor', 'provider_account', 'payment_account_id',
    ];

    protected $attributes = ['status' => 'pending', 'payout_status' => 'none', 'refunded_minor' => 0];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payout_status' => PayoutStatus::class,
            'amount_minor' => 'integer',
            'total_minor' => 'integer',
            'commission_bps' => 'integer',
            'commission_minor' => 'integer',
            'to_tenant_minor' => 'integer',
            'provider_fee_minor' => 'integer',
            'refunded_minor' => 'integer',
            'refund_due_minor' => 'integer',
            'payout_approved_at' => 'immutable_datetime',
            'consented_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    /** The tenant's share after refunds (each refund gives back its commission part). */
    public function tenantShareMinor(): int
    {
        $refunds = $this->relationLoaded('refunds') ? $this->refunds : $this->refunds()->get();

        return $this->to_tenant_minor - (int) $refunds->sum(fn (Refund $r) => $r->amount_minor - $r->commission_minor);
    }

    /** "Hesaba geçecek": paid, still in the provider pool (spec §10). */
    public function scopeAwaitingPayout(Builder $query): void
    {
        $query->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])->where('payout_status', PayoutStatus::Held);
    }

    /** "Aktarıldı": approved for transfer to the tenant's IBAN. */
    public function scopePaidOut(Builder $query): void
    {
        $query->where('payout_status', PayoutStatus::Approved);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** The e-arşiv invoice in the tenant's name (Faz 10), if one was opened. */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** The tenant's own account the order was opened with (provider_account = own). */
    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(TenantPaymentAccount::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /** A fresh time-limited link to the bought file (Faz 4). The signature covers the order id. */
    public function downloadUrl(): string
    {
        return URL::temporarySignedRoute('digital.download', now()->addHours((int) config('bukla.download_link_hours')), ['order' => $this->id]);
    }
}
