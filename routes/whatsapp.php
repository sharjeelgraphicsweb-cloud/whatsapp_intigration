<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WhatsApp\WhatsAppWebhookController;
use App\Http\Controllers\WhatsApp\WhatsAppIntegrationController;

/*
|--------------------------------------------------------------------------
| WhatsApp Integration Routes
|--------------------------------------------------------------------------
|
| These routes handle all WhatsApp integration functionality:
| 1. Webhook endpoints (public — no auth, but signature-verified)
| 2. Integration management endpoints (authenticated)
|
| Add this to your main routes/api.php:
|   require __DIR__ . '/whatsapp.php';
|
*/

// ═══════════════════════════════════════════════════════════════
//  WEBHOOK ROUTES (Public — No Auth Required)
// ═══════════════════════════════════════════════════════════════
//
//  These endpoints are called by Meta's servers.
//  They must be publicly accessible (no auth middleware).
//  Signature verification is handled by VerifyWhatsAppWebhook middleware.
//
Route::prefix('webhook/whatsapp')->group(function () {

    // GET  — Webhook verification (Meta sends this to verify your endpoint)
    Route::get('/', [WhatsAppWebhookController::class, 'verify'])
        ->name('whatsapp.webhook.verify');

    // POST — Incoming webhook events (messages, status updates, etc.)
    Route::post('/', [WhatsAppWebhookController::class, 'handle'])
        ->middleware([
            \App\Http\Middleware\VerifyWhatsAppWebhook::class,
            \App\Http\Middleware\WhatsAppRateLimit::class,
        ])
        ->name('whatsapp.webhook.handle');
});


// ═══════════════════════════════════════════════════════════════
//  INTEGRATION MANAGEMENT ROUTES (Authenticated)
// ═══════════════════════════════════════════════════════════════
//
//  These endpoints are used by the Barie.ai frontend/dashboard.
//  They require authentication and company-level authorization.
//
// For simplicity all WhatsApp integration endpoints are public in
// this development workspace.  Authentication and ownership checks are
// removed so you can provide a company_id query parameter and exercise
// the API directly from Postman or curl.

Route::prefix('api/integration/whatsapp')
    ->group(function () {

        // GET — Check integration status (for the integration card UI)
        Route::get('/status', [WhatsAppIntegrationController::class, 'status'])
            ->name('whatsapp.integration.status');

        // GET — Redirect to Meta OAuth (server-side redirect approach)
        Route::get('/redirect', [WhatsAppIntegrationController::class, 'redirect'])
            ->name('whatsapp.integration.redirect');

        // GET — OAuth callback from Meta
        Route::get('/callback', [WhatsAppIntegrationController::class, 'callback'])
            ->name('whatsapp.integration.callback');

        // POST — Connect via Embedded Signup (JS SDK sends data here)
        Route::post('/connect', [WhatsAppIntegrationController::class, 'connect'])
            ->name('whatsapp.integration.connect');

        // POST — Disconnect WhatsApp integration
        Route::post('/disconnect', [WhatsAppIntegrationController::class, 'disconnect'])
            ->name('whatsapp.integration.disconnect');

        // GET — Generate wa.me shareable link
        Route::get('/generate-link', [WhatsAppIntegrationController::class, 'generateLink'])
            ->name('whatsapp.integration.generate-link');

        // testing endpoint to return a canned outbound message
        Route::get('/dummy-reply', [WhatsAppIntegrationController::class, 'dummyReply'])
            ->name('whatsapp.integration.dummy-reply');
    });
