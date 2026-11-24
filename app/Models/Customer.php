<?php

namespace App\Models;

use App\Booking\CustomerData;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

/** Identified by phone (E.164) within a tenant; no account, no password. */
class Customer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['name', 'phone', 'email'];

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CustomerNote::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(CustomerPackage::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CustomerMessage::class);
    }

    public function dataRequests(): HasMany
    {
        return $this->hasMany(DataRequest::class);
    }

    /**
     * The "Randevularım" link (spec §7 step 7). Signed without expiry: it only fills in the
     * phone, the page itself still asks for the code (or a device that already proved it).
     */
    public function myBookingsUrl(Tenant $tenant): string
    {
        return URL::signedRoute('public.my', ['slug' => $tenant->slug, 'c' => $this->id]);
    }

    /** Pay for a package, membership or file as this customer (Faz 7): signed, no OTP, limited time. */
    public function paymentLinkUrl(Tenant $tenant, Offer $offer): string
    {
        return URL::temporarySignedRoute('public.pay', now()->addDays((int) config('payments.link_ttl_days')),
            ['slug' => $tenant->slug, 'offer' => $offer->id, 'c' => $this->id]);
    }

    /**
     * Finds or creates the customer for a phone. Never rewrites an existing name (the esnaf's
     * record wins); fills what is missing, and a verified phone may update the e-mail.
     * firstOrCreate retries the look-up inside a savepoint if a parallel first booking from
     * the same phone inserted the customer first.
     */
    public static function remember(CustomerData $data): self
    {
        $record = self::query()->firstOrCreate(
            ['phone' => $data->phone],
            ['name' => $data->name, 'email' => $data->email],
        );
        $record->name ??= $data->name;
        $record->email = $data->verified && filled($data->email) ? $data->email : ($record->email ?? $data->email);
        if ($record->isDirty()) {
            $record->save();
        }

        return $record;
    }
}
