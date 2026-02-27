<?php

namespace App\Services;

use App\Models\WhatsAppChat;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BarieAIService
{
    /**
     * Barie AI engine base URL.
     */
    protected string $baseUrl;

    /**
     * Barie AI API key.
     */
    protected string $apiKey;

    public function __construct()
    {
        $this->baseUrl = config('services.barie.ai_engine_url', 'https://api.barie.ai');
        $this->apiKey  = config('services.barie.api_key', '');
    }

    /**
     * Send a user message as a prompt to the Barie AI engine and get a reply.
     *
     * This method:
     * 1. Fetches recent chat history for context
     * 2. Sends the prompt + context to Barie AI
     * 3. Returns the AI-generated response
     *
     * @param WhatsAppChat    $chat     The chat object
     * @param WhatsAppMessage $message  The inbound message to process
     * @param string          $agentId  The Barie agent ID to use
     * @return string                   The AI-generated reply text
     */
    public function generateReply(
        WhatsAppChat $chat,
        WhatsAppMessage $message,
        string $agentId = null
    ): string {
        try {
            // ── Build conversation history for context ──────
            $history = $this->buildConversationHistory($chat);

            // ── Prepare the prompt payload ──────────────────
            $payload = [
                'agent_id'   => $agentId ?? $chat->agent_id,
                'company_id' => $chat->company_id,
                'chat_id'    => (string) $chat->id,
                'channel'    => 'whatsapp',
                'user_phone' => $chat->user_phone,
                'user_name'  => $chat->user_name,
                'prompt'     => $message->content,
                'history'    => $history,
                'metadata'   => [
                    'message_type' => $message->message_type,
                    'wa_message_id' => $message->wa_message_id,
                ],
            ];

            // ── Call Barie AI Engine ────────────────────────
            $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ])
                ->timeout(60) // AI might take time to generate
                ->post("{$this->baseUrl}/api/v1/chat/completions", $payload);

            if ($response->successful()) {
                $data = $response->json();

                // Extract the reply text from Barie AI response
                // Adjust this path based on your actual Barie AI response structure
                $reply = $data['reply']
                    ?? $data['response']
                    ?? $data['choices'][0]['message']['content']
                    ?? $data['data']['reply']
                    ?? 'I apologize, I could not generate a response at this time.';

                Log::info('Barie AI: Reply generated successfully.', [
                    'chat_id' => $chat->id,
                    'reply_length' => strlen($reply),
                ]);

                return $reply;
            }

            Log::error('Barie AI: Failed to generate reply.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return $this->getFallbackMessage();

        } catch (\Exception $e) {
            Log::error('Barie AI: Exception generating reply.', [
                'error'   => $e->getMessage(),
                'chat_id' => $chat->id,
            ]);

            return $this->getFallbackMessage();
        }
    }

    /**
     * Build conversation history from recent messages for context.
     *
     * @param WhatsAppChat $chat
     * @param int          $limit  Number of recent messages to include
     * @return array
     */
    protected function buildConversationHistory(WhatsAppChat $chat, int $limit = 20): array
    {
        $messages = WhatsAppMessage::where('chat_id', $chat->id)
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get()
            ->reverse() // Oldest first
            ->values();

        return $messages->map(function (WhatsAppMessage $msg) {
            return [
                'role'    => $msg->direction === 'inbound' ? 'user' : 'assistant',
                'content' => $msg->content,
            ];
        })->toArray();
    }

    /**
     * Create a chat session in the Barie Agent module.
     *
     * This ensures the chat appears in the Barie dashboard under the Agent module
     * with the user's WhatsApp number as the unique identifier.
     *
     * @param WhatsAppChat $chat
     * @return bool
     */
    public function createAgentChat(WhatsAppChat $chat): bool
    {
        try {
            $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type'  => 'application/json',
                ])
                ->post("{$this->baseUrl}/api/v1/agent/chats", [
                    'agent_id'        => $chat->agent_id,
                    'company_id'      => $chat->company_id,
                    'external_id'     => (string) $chat->id,
                    'channel'         => 'whatsapp',
                    'user_identifier' => $chat->user_phone,
                    'user_name'       => $chat->user_name,
                    'metadata'        => [
                        'integration_id' => $chat->integration_id,
                    ],
                ]);

            if ($response->successful()) {
                Log::info('Barie Agent: Chat created.', ['chat_id' => $chat->id]);
                return true;
            }

            Log::error('Barie Agent: Failed to create chat.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('Barie Agent: Exception creating chat.', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Sync a message to the Barie Agent module.
     *
     * @param WhatsAppChat    $chat
     * @param WhatsAppMessage $message
     * @return bool
     */
    public function syncMessageToAgent(WhatsAppChat $chat, WhatsAppMessage $message): bool
    {
        try {
            $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $this->apiKey,
                    'Content-Type'  => 'application/json',
                ])
                ->post("{$this->baseUrl}/api/v1/agent/chats/{$chat->id}/messages", [
                    'role'    => $message->direction === 'inbound' ? 'user' : 'assistant',
                    'content' => $message->content,
                    'channel' => 'whatsapp',
                    'metadata' => [
                        'wa_message_id' => $message->wa_message_id,
                        'message_type'  => $message->message_type,
                    ],
                ]);

            return $response->successful();

        } catch (\Exception $e) {
            Log::error('Barie Agent: Exception syncing message.', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Fallback message when AI fails to generate a reply.
     */
    protected function getFallbackMessage(): string
    {
        return config(
            'services.barie.fallback_message',
            'I apologize, but I am unable to process your request at the moment. Please try again later.'
        );
    }
}
