<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class WhatsAppMessage extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'whatsapp_messages';

    protected $fillable = [
        'chat_id',
        'company_id',
        'wa_message_id',        // WhatsApp message ID (wamid.xxx) for deduplication
        'direction',            // inbound | outbound
        'sender_phone',
        'recipient_phone',
        'message_type',         // text, image, audio, document, etc.
        'content',              // message body / text
        'media_url',            // URL for media messages
        'media_mime_type',
        'status',               // sent, delivered, read, failed
        'is_prompt',            // true if sent as prompt to Barie AI
        'ai_response',          // Barie AI generated response (for outbound)
        'error',                // error details if failed
        'metadata',             // extra data
    ];

    protected $casts = [
        'is_prompt' => 'boolean',
        'metadata'  => 'array',
    ];

    // ─── Relationships ──────────────────────────────────────

    public function chat()
    {
        return $this->belongsTo(WhatsAppChat::class, 'chat_id');
    }

    // ─── Scopes ─────────────────────────────────────────────

    public function scopeInbound($query)
    {
        return $query->where('direction', 'inbound');
    }

    public function scopeOutbound($query)
    {
        return $query->where('direction', 'outbound');
    }

    public function scopeByWaMessageId($query, string $waMessageId)
    {
        return $query->where('wa_message_id', $waMessageId);
    }

    // ─── Helpers ────────────────────────────────────────────

    /**
     * Check if this message already exists (deduplication).
     */
    public static function isDuplicate(string $waMessageId): bool
    {
        return self::where('wa_message_id', $waMessageId)->exists();
    }
}
