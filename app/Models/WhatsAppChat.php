<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class WhatsAppChat extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'whatsapp_chats';

    protected $fillable = [
        'company_id',
        'integration_id',
        'agent_id',
        'user_phone',           // WhatsApp user phone number (wa_id)
        'user_name',            // WhatsApp profile name
        'channel',              // always "whatsapp"
        'status',               // active, closed, expired
        'last_message_at',
        'conversation_window_expires_at', // 24-hour window tracking
        'metadata',             // extra data (e.g., referral source, entry URL)
    ];

    protected $casts = [
        'last_message_at'               => 'datetime',
        'conversation_window_expires_at' => 'datetime',
        'metadata'                       => 'array',
    ];

    // ─── Relationships ──────────────────────────────────────

    public function messages()
    {
        return $this->hasMany(WhatsAppMessage::class, 'chat_id');
    }

    public function integration()
    {
        return $this->belongsTo(WhatsAppIntegration::class, 'integration_id');
    }

    // ─── Scopes ─────────────────────────────────────────────

    public function scopeForCompany($query, string $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    public function scopeByUserPhone($query, string $phone)
    {
        return $query->where('user_phone', $phone);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    // ─── Helpers ────────────────────────────────────────────

    /**
     * Check if the 24-hour conversation window is still open.
     */
    public function isWindowOpen(): bool
    {
        if (!$this->conversation_window_expires_at) {
            return false;
        }
        return $this->conversation_window_expires_at->isFuture();
    }

    /**
     * Refresh the 24-hour conversation window from now.
     */
    public function refreshConversationWindow(): void
    {
        $this->update([
            'conversation_window_expires_at' => now()->addHours(24),
            'last_message_at'                => now(),
            'status'                         => 'active',
        ]);
    }

    /**
     * Find or create a chat for the given phone number and integration.
     */
    public static function findOrCreateChat(
        string $companyId,
        string $integrationId,
        string $userPhone,
        string $userName = null,
        string $agentId = null
    ): self {
        $chat = self::where('company_id', $companyId)
            ->where('integration_id', $integrationId)
            ->where('user_phone', $userPhone)
            ->where('channel', 'whatsapp')
            ->first();

        if (!$chat) {
            $chat = self::create([
                'company_id'                     => $companyId,
                'integration_id'                 => $integrationId,
                'agent_id'                       => $agentId,
                'user_phone'                     => $userPhone,
                'user_name'                      => $userName,
                'channel'                        => 'whatsapp',
                'status'                         => 'active',
                'last_message_at'                => now(),
                'conversation_window_expires_at' => now()->addHours(24),
                'metadata'                       => [],
            ]);
        }

        return $chat;
    }
}
