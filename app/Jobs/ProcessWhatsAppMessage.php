<?php

namespace App\Jobs;

use App\Models\WhatsAppChat;
use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppMessage;
use App\Services\BarieAIService;
use App\Services\WhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * Number of seconds to wait before retrying.
     */
    public int $backoff = 5;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected string $messageId,
        protected string $chatId,
        protected string $integrationId
    ) {}

    /**
     * Execute the job.
     *
     * Complete flow:
     * 1. Load message, chat, and integration from DB
     * 2. Ensure chat exists in Barie Agent module
     * 3. Send message as prompt to Barie AI engine
     * 4. Store AI reply in database
     * 5. Send reply back to user via WhatsApp Cloud API
     * 6. Sync reply to Barie Agent module
     */
    public function handle(
        WhatsAppService $whatsAppService,
        BarieAIService $barieService
    ): void {
        // ── 1. Load entities ────────────────────────────────
        $message     = WhatsAppMessage::find($this->messageId);
        $chat        = WhatsAppChat::find($this->chatId);
        $integration = WhatsAppIntegration::find($this->integrationId);

        if (!$message || !$chat || !$integration) {
            Log::error('ProcessWhatsAppMessage: Missing entities.', [
                'message_id'     => $this->messageId,
                'chat_id'        => $this->chatId,
                'integration_id' => $this->integrationId,
            ]);
            return;
        }

        if (!$integration->isConnected()) {
            Log::warning('ProcessWhatsAppMessage: Integration is not connected.');
            return;
        }

        // ── 2. Ensure chat exists in Barie Agent module ─────
        $barieService->createAgentChat($chat);

        // ── 3. Sync inbound message to Barie Agent ─────────
        $barieService->syncMessageToAgent($chat, $message);

        // ── 4. Generate AI reply ────────────────────────────
        $replyText = $barieService->generateReply(
            chat: $chat,
            message: $message,
            agentId: $chat->agent_id
        );

        // ── 5. Store outbound reply in database ─────────────
        $replyMessage = WhatsAppMessage::create([
            'chat_id'         => $chat->id,
            'company_id'      => $integration->company_id,
            'direction'       => 'outbound',
            'sender_phone'    => $integration->display_phone_number,
            'recipient_phone' => $chat->user_phone,
            'message_type'    => 'text',
            'content'         => $replyText,
            'status'          => 'pending',
            'is_prompt'       => false,
            'ai_response'     => $replyText,
        ]);

        // ── 6. Send reply via WhatsApp Cloud API ────────────
        $result = $whatsAppService->sendTextMessage(
            integration: $integration,
            to: $chat->user_phone,
            text: $replyText,
            replyToMsgId: $message->wa_message_id
        );

        if ($result) {
            $waMessageId = $result['messages'][0]['id'] ?? null;
            $replyMessage->update([
                'wa_message_id' => $waMessageId,
                'status'        => 'sent',
            ]);
        } else {
            $replyMessage->update([
                'status' => 'failed',
                'error'  => 'Failed to send via WhatsApp Cloud API',
            ]);
        }

        // ── 7. Sync outbound reply to Barie Agent ──────────
        $barieService->syncMessageToAgent($chat, $replyMessage);

        Log::info('ProcessWhatsAppMessage: Complete.', [
            'chat_id'    => $chat->id,
            'user_phone' => $chat->user_phone,
            'status'     => $result ? 'sent' : 'failed',
        ]);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessWhatsAppMessage: Job failed.', [
            'message_id' => $this->messageId,
            'error'      => $exception->getMessage(),
        ]);
    }
}
