<?php

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppIntegration;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class WhatsAppIntegrationController extends Controller
{
    public function __construct(
        protected WhatsAppService $whatsAppService
    ) {}

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  GET /api/integration/whatsapp/status                │
     * │                                                      │
     * │  Returns the current WhatsApp integration status     │
     * │  for the authenticated user's company.               │
     * │  Used by the frontend to show the integration card.  │
     * └──────────────────────────────────────────────────────┘
     */
    public function status(Request $request): JsonResponse
    {
        $companyId = $request->get('company_id');

        $integration = WhatsAppIntegration::forCompany($companyId)
            ->where('type', 'whatsapp')
            ->first();

        if (!$integration) {
            return response()->json([
                'connected'    => false,
                'status'       => 'not_connected',
                'phone_number' => null,
                'waba_id'      => null,
            ]);
        }

        return response()->json([
            'connected'            => $integration->isConnected(),
            'status'               => $integration->status,
            'phone_number'         => $integration->display_phone_number,
            'waba_id'              => $integration->waba_id,
            'phone_number_id'      => $integration->phone_number_id,
            'connected_at'         => $integration->connected_at?->toISOString(),
            'token_expires_at'     => $integration->token_expires_at?->toISOString(),
            'is_token_expired'     => $integration->isTokenExpired(),
            'wa_me_link'           => $integration->isConnected()
                ? $this->whatsAppService->generateWaMeLink($integration->display_phone_number)
                : null,
        ]);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  GET /api/integration/whatsapp/redirect              │
     * │                                                      │
     * │  Redirects the user to Meta's OAuth authorization    │
     * │  page. This is the server-side redirect approach.    │
     * │                                                      │
     * │  NOTE: If using Embedded Signup (JS SDK), this       │
     * │  endpoint is NOT needed. The JS SDK handles the      │
     * │  popup directly. This is an alternative approach.    │
     * └──────────────────────────────────────────────────────┘
     */
    public function redirect(Request $request): \Illuminate\Http\RedirectResponse
    {
        $appId       = config('services.whatsapp.app_id');
        $redirectUri = config('services.whatsapp.redirect_uri');
        $configId    = config('services.whatsapp.config_id');

        // Build Meta OAuth URL
        $params = http_build_query([
            'client_id'     => $appId,
            'redirect_uri'  => $redirectUri,
            'config_id'     => $configId,
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'scope'         => 'whatsapp_business_management,whatsapp_business_messaging',
        ]);

        $authUrl = "https://www.facebook.com/v21.0/dialog/oauth?{$params}";

        return redirect()->away($authUrl);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  GET /api/integration/whatsapp/callback              │
     * │                                                      │
     * │  Callback URL for Meta OAuth redirect flow.          │
     * │  Receives the authorization code and exchanges it    │
     * │  for an access token.                                │
     * │                                                      │
     * │  NOTE: If using Embedded Signup (JS SDK), the        │
     * │  frontend sends the code via the /connect endpoint.  │
     * └──────────────────────────────────────────────────────┘
     */
    public function callback(Request $request): JsonResponse
    {
        $code = $request->query('code');

        if (!$code) {
            return response()->json([
                'error' => 'Authorization code not received.'
            ], 400);
        }

        return $this->processConnection($request, $code);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  POST /api/integration/whatsapp/connect              │
     * │                                                      │
     * │  Receives data from the Embedded Signup (JS SDK)     │
     * │  frontend flow. The frontend sends:                  │
     * │  - code: exchangeable token code                     │
     * │  - phone_number_id: business phone number ID         │
     * │  - waba_id: WhatsApp Business Account ID             │
     * │  - business_id: Business Portfolio ID                │
     * └──────────────────────────────────────────────────────┘
     */
    public function connect(Request $request): JsonResponse
    {
        $request->validate([
            'code'            => 'required|string',
            'phone_number_id' => 'required|string',
            'waba_id'         => 'required|string',
            'business_id'     => 'nullable|string',
        ]);

        return $this->processConnection(
            $request,
            $request->input('code'),
            $request->input('phone_number_id'),
            $request->input('waba_id'),
            $request->input('business_id')
        );
    }

    /**
     * Core connection processing logic.
     * Exchanges code for token, registers phone, subscribes webhooks.
     */
    protected function processConnection(
        Request $request,
        string $code,
        ?string $phoneNumberId = null,
        ?string $wabaId = null,
        ?string $businessId = null
    ): JsonResponse {
        $companyId = $request->get('company_id');
        $userId    = $request->user()?->id;

        // ── Step 1: Exchange code for access token ──────────
        $tokenData = $this->whatsAppService->exchangeCodeForToken($code);

        if (!$tokenData || !isset($tokenData['access_token'])) {
            Log::error('WhatsApp Connect: Failed to exchange code for token.');
            return response()->json([
                'error' => 'Failed to exchange authorization code for access token.'
            ], 400);
        }

        $accessToken = $tokenData['access_token'];

        // ── Step 2: Register phone number for Cloud API ─────
        if ($phoneNumberId) {
            $this->whatsAppService->registerPhoneNumber($phoneNumberId, $accessToken);
        }

        // ── Step 3: Subscribe to webhooks on the WABA ───────
        if ($wabaId) {
            $this->whatsAppService->subscribeToWebhooks($wabaId, $accessToken);
        }

        // ── Step 4: Get phone number details ────────────────
        $displayPhoneNumber = $this->getPhoneNumberDetails($phoneNumberId, $accessToken);

        // ── Step 5: Store integration in database ───────────
        $verifyToken = WhatsAppIntegration::generateVerifyToken();

        $integration = WhatsAppIntegration::updateOrCreate(
            [
                'company_id' => $companyId,
                'type'       => 'whatsapp',
            ],
            [
                'user_id'               => $userId,
                'access_token'          => $accessToken,
                'phone_number_id'       => $phoneNumberId,
                'waba_id'               => $wabaId,
                'business_portfolio_id' => $businessId,
                'display_phone_number'  => $displayPhoneNumber,
                'webhook_verify_token'  => $verifyToken,
                'status'                => 'connected',
                'token_expires_at'      => isset($tokenData['expires_in'])
                    ? now()->addSeconds($tokenData['expires_in'])
                    : now()->addDays(60),
                'connected_at'          => now(),
                'disconnected_at'       => null,
                'meta_app_id'           => config('services.whatsapp.app_id'),
                'permissions'           => [
                    'whatsapp_business_management',
                    'whatsapp_business_messaging',
                ],
            ]
        );

        Log::info('WhatsApp Connect: Integration created successfully.', [
            'company_id'      => $companyId,
            'integration_id'  => $integration->id,
            'phone_number_id' => $phoneNumberId,
        ]);

        return response()->json([
            'success'    => true,
            'message'    => 'WhatsApp connected successfully!',
            'integration' => [
                'id'             => $integration->id,
                'status'         => $integration->status,
                'phone_number'   => $displayPhoneNumber,
                'waba_id'        => $wabaId,
                'connected_at'   => $integration->connected_at->toISOString(),
                'wa_me_link'     => $this->whatsAppService->generateWaMeLink(
                    $displayPhoneNumber ?? ''
                ),
            ],
        ]);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  POST /api/integration/whatsapp/disconnect           │
     * │                                                      │
     * │  Disconnects the WhatsApp integration.               │
     * │  Revokes access and updates status.                  │
     * └──────────────────────────────────────────────────────┘
     */
    public function disconnect(Request $request): JsonResponse
    {
        $companyId = $request->get('company_id');

        $integration = WhatsAppIntegration::forCompany($companyId)
            ->where('type', 'whatsapp')
            ->first();

        if (!$integration) {
            return response()->json([
                'error' => 'No WhatsApp integration found.'
            ], 404);
        }

        $integration->update([
            'status'          => 'disconnected',
            'disconnected_at' => now(),
            'access_token'    => null,
        ]);

        Log::info('WhatsApp Disconnect: Integration disconnected.', [
            'company_id'     => $companyId,
            'integration_id' => $integration->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'WhatsApp disconnected successfully.',
        ]);
    }

    /**
     * ┌──────────────────────────────────────────────────────┐
     * │  GET /api/integration/whatsapp/generate-link         │
     * │                                                      │
     * │  Generate a wa.me click-to-chat URL for sharing.     │
     * └──────────────────────────────────────────────────────┘
     */
    public function generateLink(Request $request): JsonResponse
    {
        // require a company_id – otherwise the query becomes unrestricted and the
        // framework will happily start a session (writing a null ID to the
        // database).  that in turn triggers the duplicate-key error you saw.
        $companyId = $request->get('company_id');
        if (!$companyId) {
            return response()->json([
                'error' => 'company_id query parameter is required.'
            ], 400);
        }

        $prefilledMessage = $request->query('message', 'Hi! I want to chat with Barie AI.');

        $integration = WhatsAppIntegration::forCompany($companyId)
            ->connected()
            ->first();

        if (!$integration || !$integration->display_phone_number) {
            return response()->json([
                'error' => 'No connected WhatsApp integration found.'
            ], 404);
        }

        $link = $this->whatsAppService->generateWaMeLink(
            $integration->display_phone_number,
            $prefilledMessage
        );

        return response()->json([
            'success' => true,
            'link'    => $link,
            'qr_data' => $link, // Can be used to generate QR code on frontend
        ]);
    }

    /**
     * GET /api/integration/whatsapp/dummy-reply
     *
     * Returns the most recent outbound message for the given company. This is
     * used for testing/demo so that a fixed reply can be seeded and fetched
     * by clients without needing the real WhatsApp API.
     */
    public function dummyReply(Request $request): JsonResponse
    {
        $companyId = $request->get('company_id');
        if (!$companyId) {
            return response()->json(['error' => 'company_id is required'], 400);
        }

        $message = \App\Models\WhatsAppMessage::where('company_id', $companyId)
            ->where('direction', 'outbound')
            ->latest('created_at')
            ->first();

        if (!$message) {
            return response()->json(['error' => 'No message found for company'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => $message->content,
        ]);
    }

    /**
     * Fetch the display phone number from Meta API.
     */
    protected function getPhoneNumberDetails(
        ?string $phoneNumberId,
        string $accessToken
    ): ?string {
        if (!$phoneNumberId) {
            return null;
        }

        try {
            $apiVersion = config('services.whatsapp.api_version', 'v21.0');
            $response = \Illuminate\Support\Facades\Http::withToken($accessToken)
                ->get("https://graph.facebook.com/{$apiVersion}/{$phoneNumberId}", [
                    'fields' => 'display_phone_number,verified_name',
                ]);

            if ($response->successful()) {
                return $response->json('display_phone_number');
            }
        } catch (\Exception $e) {
            Log::error('WhatsApp: Failed to get phone number details.', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
