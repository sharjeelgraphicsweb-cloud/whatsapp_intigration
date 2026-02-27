<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use Illuminate\Support\Str;

class WhatsAppIntegration extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'whatsapp_integrations';

    protected $fillable = [
        'company_id',
        'user_id',
        'type',
        'access_token',
        'phone_number_id',
        'waba_id',              // WhatsApp Business Account ID
        'business_portfolio_id',
        'display_phone_number',
        'webhook_verify_token',
        'status',               // connected, disconnected, expired, pending
        'token_expires_at',
        'connected_at',
        'disconnected_at',
        'meta_app_id',
        'permissions',          // array of granted permissions
    ];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'connected_at'     => 'datetime',
        'disconnected_at'  => 'datetime',
        'permissions'      => 'array',
    ];

    protected $hidden = [
        'access_token',
        'webhook_verify_token',
    ];

    // ─── Scopes ─────────────────────────────────────────────

    public function scopeConnected($query)
    {
        return $query->where('status', 'connected');
    }

    public function scopeForCompany($query, string $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeByPhoneNumberId($query, string $phoneNumberId)
    {
        return $query->where('phone_number_id', $phoneNumberId);
    }

    // ─── Helpers ────────────────────────────────────────────

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function isTokenExpired(): bool
    {
        if (!$this->token_expires_at) {
            return false;
        }
        return $this->token_expires_at->isPast();
    }

    /**
     * Generate a unique webhook verify token for this integration.
     */
    public static function generateVerifyToken(): string
    {
        return 'barie_wa_' . Str::random(32);
    }

    /**
     * Get the decrypted access token.
     */
    public function getDecryptedToken(): string
    {
        return decrypt($this->access_token);
    }

    /**
     * Set the access token (encrypted).
     */
    public function setAccessTokenAttribute($value)
    {
        $this->attributes['access_token'] = encrypt($value);
    }
}
