<?php

namespace App\Models;

use App\Booking\CustomerData;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Identified by phone (E.164) within a tenant; no account, no password. */
class Customer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['name', 'phone', 'email'];

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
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
