<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    public function __construct(
        protected WhatsAppService $whatsAppService
    ) {}

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  GET /webhook/whatsapp                               │
     * │                                                      │
     * │  Webhook Verification Endpoint                       │
     * │  Meta sends a GET request with hub.mode,             │
     * │  hub.challenge, and hub.verify_token to verify       │
     * │  your webhook endpoint.                              │
     * └──────────────────────────────────────────────────────┘
     */
    public function verify(Request $request): Response
    {
        $mode        = $request->query('hub_mode');
        $challenge   = $request->query('hub_challenge');
        $verifyToken = $request->query('hub_verify_token');

        Log::info('WhatsApp Webhook: Verification request received.', [
            'mode'         => $mode,
            'verify_token' => $verifyToken,
        ]);

        // The verify token configured in Meta App Dashboard
        $expectedToken = config('services.whatsapp.webhook_verify_token');

        if ($mode === 'subscribe' && $verifyToken === $expectedToken) {
            Log::info('WhatsApp Webhook: Verification successful.');
            return response($challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        Log::warning('WhatsApp Webhook: Verification failed.', [
            'expected_token' => $expectedToken,
            'received_token' => $verifyToken,
        ]);

        return response('Verification failed', 403);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  POST /webhook/whatsapp                              │
     * │                                                      │
     * │  Webhook Handler Endpoint                            │
     * │  Receives all webhook events from Meta including:    │
     * │  - Incoming messages from users                      │
     * │  - Message status updates (sent/delivered/read)      │
     * │  - Errors                                            │
     * │                                                      │
     * │  IMPORTANT: Must respond with 200 quickly.           │
     * │  Heavy processing is dispatched to queue jobs.       │
     * └──────────────────────────────────────────────────────┘
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->json()->all();

        Log::info('WhatsApp Webhook: Payload received.', [
            'object' => $payload['object'] ?? 'unknown',
        ]);

        // Process the webhook payload asynchronously
        // The WhatsAppService dispatches jobs for message processing
        try {
            $this->whatsAppService->processWebhook($payload);
        } catch (\Exception $e) {
            Log::error('WhatsApp Webhook: Error processing payload.', [
                'error' => $e->getMessage(),
            ]);
            // Still return 200 to prevent Meta from retrying
        }

        // MUST return 200 immediately — Meta expects a fast response
        return response()->json(['status' => 'received'], 200);
    }
}
