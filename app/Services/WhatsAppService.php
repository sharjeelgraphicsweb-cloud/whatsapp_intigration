<?php

namespace App\Services;

use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppChat;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    /**
     * Meta Graph API base URL.
     */
    protected string $graphApiUrl;

    /**
     * Graph API version.
     */
    protected string $apiVersion;

    public function __construct()
    {
        $this->apiVersion = config('services.whatsapp.api_version', 'v21.0');
        $this->graphApiUrl = "https://graph.facebook.com/{$this->apiVersion}";
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBHOOK PROCESSING
    // ═══════════════════════════════════════════════════════════

    /**
     * Parse and process the incoming webhook payload from Meta.
     *
     * @param array $payload  Raw webhook JSON payload
     * @return void
     */
    public function processWebhook(array $payload): void
    {
        // Ensure it's a WhatsApp Business Account event
        if (($payload['object'] ?? '') !== 'whatsapp_business_account') {
            Log::info('WhatsApp Webhook: Ignoring non-WABA event.');
            return;
        }

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                $field = $change['field'] ?? '';

                if ($field !== 'messages') {
                    continue;
                }

                // Process incoming messages
                if (isset($value['messages'])) {
                    $this->handleIncomingMessages($value);
                }

                // Process message status updates
                if (isset($value['statuses'])) {
                    $this->handleStatusUpdates($value['statuses']);
                }
            }
        }
    }

    /**
     * Handle incoming messages from users.
     */
    protected function handleIncomingMessages(array $value): void
    {
        $metadata     = $value['metadata'] ?? [];
        $phoneNumberId = $metadata['phone_number_id'] ?? null;
        $contacts     = $value['contacts'] ?? [];
        $messages     = $value['messages'] ?? [];

        if (!$phoneNumberId) {
            Log::warning('WhatsApp Webhook: Missing phone_number_id in metadata.');
            return;
        }

        // Find the integration by phone_number_id
        $integration = WhatsAppIntegration::byPhoneNumberId($phoneNumberId)
            ->connected()
            ->first();

        if (!$integration) {
            Log::warning("WhatsApp Webhook: No connected integration for phone_number_id: {$phoneNumberId}");
            return;
        }

        foreach ($messages as $index => $message) {
            $waMessageId = $message['id'] ?? null;
            $from        = $message['from'] ?? null;
            $timestamp   = $message['timestamp'] ?? null;
            $type        = $message['type'] ?? 'text';

            // ── Deduplication ───────────────────────────────
            if ($waMessageId && WhatsAppMessage::isDuplicate($waMessageId)) {
                Log::info("WhatsApp Webhook: Duplicate message skipped: {$waMessageId}");
                continue;
            }

            // ── Extract contact name ────────────────────────
            $contactName = $contacts[$index]['profile']['name'] ?? 'Unknown';

            // ── Extract message content ─────────────────────
            $content = $this->extractMessageContent($message, $type);

            // ── Find or create chat ─────────────────────────
            $chat = WhatsAppChat::findOrCreateChat(
                companyId: $integration->company_id,
                integrationId: $integration->id,
                userPhone: $from,
                userName: $contactName,
                agentId: $integration->agent_id ?? null
            );

            // Refresh the 24-hour conversation window
            $chat->refreshConversationWindow();

            // ── Store inbound message ───────────────────────
            $storedMessage = WhatsAppMessage::create([
                'chat_id'        => $chat->id,
                'company_id'     => $integration->company_id,
                'wa_message_id'  => $waMessageId,
                'direction'      => 'inbound',
                'sender_phone'   => $from,
                'recipient_phone' => $metadata['display_phone_number'] ?? null,
                'message_type'   => $type,
                'content'        => $content,
                'status'         => 'received',
                'is_prompt'      => true,
                'metadata'       => [
                    'timestamp'    => $timestamp,
                    'contact_name' => $contactName,
                ],
            ]);

            // ── Dispatch job to process with Barie AI ───────
            // Using a job for async processing so webhook responds quickly
            \App\Jobs\ProcessWhatsAppMessage::dispatch(
                $storedMessage->id,
                $chat->id,
                $integration->id
            );
        }
    }

    /**
     * Extract text content from different message types.
     */
    protected function extractMessageContent(array $message, string $type): string
    {
        return match ($type) {
            'text'        => $message['text']['body'] ?? '',
            'image'       => $message['image']['caption'] ?? '[Image received]',
            'audio'       => '[Audio message received]',
            'video'       => $message['video']['caption'] ?? '[Video received]',
            'document'    => $message['document']['caption'] ?? '[Document received]',
            'location'    => sprintf(
                'Location: %s, %s',
                $message['location']['latitude'] ?? '',
                $message['location']['longitude'] ?? ''
            ),
            'sticker'     => '[Sticker received]',
            'contacts'    => '[Contact shared]',
            'interactive' => $this->extractInteractiveContent($message),
            'button'      => $message['button']['text'] ?? '[Button clicked]',
            'reaction'    => $message['reaction']['emoji'] ?? '[Reaction]',
            default       => "[Unsupported message type: {$type}]",
        };
    }

    /**
     * Extract content from interactive messages (list replies, button replies).
     */
    protected function extractInteractiveContent(array $message): string
    {
        $interactive = $message['interactive'] ?? [];
        $type = $interactive['type'] ?? '';

        return match ($type) {
            'button_reply' => $interactive['button_reply']['title'] ?? '[Button reply]',
            'list_reply'   => $interactive['list_reply']['title'] ?? '[List reply]',
            default        => '[Interactive message]',
        };
    }

    /**
     * Handle outgoing message status updates (sent, delivered, read).
     */
    protected function handleStatusUpdates(array $statuses): void
    {
        foreach ($statuses as $status) {
            $waMessageId = $status['id'] ?? null;
            $statusValue = $status['status'] ?? null;

            if (!$waMessageId || !$statusValue) {
                continue;
            }

            $message = WhatsAppMessage::where('wa_message_id', $waMessageId)->first();

            if ($message) {
                $message->update(['status' => $statusValue]);
            }
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  SENDING MESSAGES
    // ═══════════════════════════════════════════════════════════

    /**
     * Send a text message to a WhatsApp user.
     *
     * @param WhatsAppIntegration $integration
     * @param string              $to           Recipient phone number
     * @param string              $text         Message body
     * @param string|null         $replyToMsgId Optional: reply to a specific message
     * @return array|null
     */
    public function sendTextMessage(
        WhatsAppIntegration $integration,
        string $to,
        string $text,
        ?string $replyToMsgId = null
    ): ?array {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'text',
            'text'              => [
                'preview_url' => false,
                'body'        => $text,
            ],
        ];

        // Add context for reply
        if ($replyToMsgId) {
            $payload['context'] = [
                'message_id' => $replyToMsgId,
            ];
        }

        return $this->sendMessage($integration, $payload);
    }

    /**
     * Send a template message (required for initiating conversations outside 24h window).
     *
     * @param WhatsAppIntegration $integration
     * @param string              $to
     * @param string              $templateName
     * @param string              $languageCode
     * @param array               $components   Template components (header, body, button params)
     * @return array|null
     */
    public function sendTemplateMessage(
        WhatsAppIntegration $integration,
        string $to,
        string $templateName,
        string $languageCode = 'en_US',
        array $components = []
    ): ?array {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'template',
            'template'          => [
                'name'     => $templateName,
                'language' => [
                    'code' => $languageCode,
                ],
            ],
        ];

        if (!empty($components)) {
            $payload['template']['components'] = $components;
        }

        return $this->sendMessage($integration, $payload);
    }

    /**
     * Core method to send a message via the Meta Cloud API.
     */
    protected function sendMessage(WhatsAppIntegration $integration, array $payload): ?array
    {
        $url = "{$this->graphApiUrl}/{$integration->phone_number_id}/messages";

        try {
            $response = Http::withToken($integration->getDecryptedToken())
                ->timeout(30)
                ->post($url, $payload);

            if ($response->successful()) {
                $data = $response->json();
                Log::info('WhatsApp: Message sent successfully.', [
                    'to'         => $payload['to'],
                    'message_id' => $data['messages'][0]['id'] ?? null,
                ]);
                return $data;
            }

            Log::error('WhatsApp: Failed to send message.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return null;

        } catch (\Exception $e) {
            Log::error('WhatsApp: Exception sending message.', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  OAUTH / EMBEDDED SIGNUP
    // ═══════════════════════════════════════════════════════════

    /**
     * Exchange the authorization code for a long-lived access token.
     *
     * @param string $code  The code returned from Embedded Signup
     * @return array|null   Contains 'access_token' and 'token_type'
     */
    public function exchangeCodeForToken(string $code): ?array
    {
        $url = "{$this->graphApiUrl}/oauth/access_token";

        try {
            $response = Http::get($url, [
                'client_id'     => config('services.whatsapp.app_id'),
                'client_secret' => config('services.whatsapp.app_secret'),
                'code'          => $code,
            ]);

            if ($response->successful()) {
                return $response->json();
            }

            Log::error('WhatsApp OAuth: Failed to exchange code.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return null;

        } catch (\Exception $e) {
            Log::error('WhatsApp OAuth: Exception exchanging code.', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Subscribe the app to webhooks on a WABA.
     *
     * @param string $wabaId       WhatsApp Business Account ID
     * @param string $accessToken  Business token
     * @return bool
     */
    public function subscribeToWebhooks(string $wabaId, string $accessToken): bool
    {
        $url = "{$this->graphApiUrl}/{$wabaId}/subscribed_apps";

        try {
            $response = Http::withToken($accessToken)
                ->post($url);

            if ($response->successful()) {
                Log::info("WhatsApp: Subscribed to webhooks for WABA: {$wabaId}");
                return true;
            }

            Log::error('WhatsApp: Failed to subscribe to webhooks.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('WhatsApp: Exception subscribing to webhooks.', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Register a phone number for Cloud API.
     *
     * @param string $phoneNumberId
     * @param string $accessToken
     * @return bool
     */
    public function registerPhoneNumber(string $phoneNumberId, string $accessToken): bool
    {
        $url = "{$this->graphApiUrl}/{$phoneNumberId}/register";

        try {
            $response = Http::withToken($accessToken)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'pin'               => config('services.whatsapp.two_step_pin', '123456'),
                ]);

            if ($response->successful()) {
                Log::info("WhatsApp: Phone number registered: {$phoneNumberId}");
                return true;
            }

            Log::error('WhatsApp: Failed to register phone number.', [
                'status' => $response->status(),
                'body'   => $response->json(),
            ]);

            return false;

        } catch (\Exception $e) {
            Log::error('WhatsApp: Exception registering phone number.', [
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  URL GENERATION
    // ═══════════════════════════════════════════════════════════

    /**
     * Generate a wa.me click-to-chat URL.
     *
     * @param string      $phoneNumber  Business phone number (international format, no +)
     * @param string|null $prefilledMsg Optional prefilled message
     * @return string
     */
    public function generateWaMeLink(string $phoneNumber, ?string $prefilledMsg = null): string
    {
        // Remove any non-numeric characters
        $phoneNumber = preg_replace('/[^0-9]/', '', $phoneNumber);

        $url = "https://wa.me/{$phoneNumber}";

        if ($prefilledMsg) {
            $url .= '?text=' . urlencode($prefilledMsg);
        }

        return $url;
    }
}
