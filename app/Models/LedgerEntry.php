<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One line of the esnaf's simple books (spec §12 "ön muhasebe"). source=auto lines come from platform sales. */
class LedgerEntry extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['occurred_on', 'type', 'category', 'amount_minor', 'description', 'order_id', 'refund_id', 'source'];

    protected function casts(): array
    {
        return ['occurred_on' => 'date:Y-m-d', 'amount_minor' => 'integer'];
    }

    public function isAutomatic(): bool
    {
        return $this->source === 'auto';
    }
}
