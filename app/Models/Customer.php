<?php

namespace App\Models;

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
}
