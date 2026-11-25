<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** The tenant's own WhatsApp number, connected with Embedded Signup (spec §9). One per tenant. */
class WhatsAppConnection extends Model
{
    use BelongsToTenant, HasFactory;

    protected $table = 'whatsapp_connections';

    protected $fillable = [
        'waba_id', 'phone_number_id', 'display_phone', 'access_token', 'coexistence', 'status', 'last_error',
        'templates', 'connected_at', 'disconnected_at', 'ai_enabled',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'coexistence' => 'boolean',
            'ai_enabled' => 'boolean',
            'templates' => 'array',
            'connected_at' => 'immutable_datetime',
            'disconnected_at' => 'immutable_datetime',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected' && $this->access_token !== null;
    }

    /**
     * Meta approves each language's copy of a template on its own, so statuses are kept per language
     * ("bukla_randevu_onay:tr"): switching the page language back and forth never loses an approval.
     */
    public static function templateKey(string $name, string $locale): string
    {
        return "{$name}:{$locale}";
    }

    public function templateStatus(string $name, string $locale): ?string
    {
        return $this->templates[self::templateKey($name, $locale)] ?? null;
    }
}
