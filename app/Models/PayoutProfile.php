<?php

namespace App\Models;

use App\Enums\PayoutProfileStatus;
use App\Enums\SubMerchantType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A tenant's payout details, registered with the provider as a marketplace sub-merchant (spec §10). */
class PayoutProfile extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'type', 'contact_name', 'contact_surname', 'email', 'gsm_number', 'address',
        'iban', 'identity_number', 'tax_number', 'tax_office', 'legal_company_title',
    ];

    protected $hidden = ['iban', 'identity_number', 'tax_number'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'type' => SubMerchantType::class,
            'status' => PayoutProfileStatus::class,
            'iban' => 'encrypted',
            'identity_number' => 'encrypted',
            'tax_number' => 'encrypted',
            'registered_at' => 'immutable_datetime',
        ];
    }
}
