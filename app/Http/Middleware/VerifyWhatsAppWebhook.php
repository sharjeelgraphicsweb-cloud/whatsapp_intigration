<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class VerifyWhatsAppWebhook
{
    /**
     * Verify that the incoming webhook request is genuinely from Meta.
     *
     * Meta signs every webhook POST request with an HMAC-SHA256 hash
     * using your App Secret as the key. This middleware validates that
     * signature to prevent spoofed requests.
     *
     * For GET (verification) requests, this middleware is skipped.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // GET requests are webhook verification — skip signature check
        if ($request->isMethod('GET')) {
            return $next($request);
        }

        $appSecret = config('services.whatsapp.app_secret');

        if (empty($appSecret)) {
            Log::error('WhatsApp Webhook: App secret is not configured.');
            return response()->json(['error' => 'Server configuration error'], 500);
        }

        $signature = $request->header('X-Hub-Signature-256');

        if (empty($signature)) {
            Log::warning('WhatsApp Webhook: Missing X-Hub-Signature-256 header.');
            return response()->json(['error' => 'Missing signature'], 401);
        }

        // Extract the hash from "sha256=<hash>"
        $expectedHash = hash_hmac('sha256', $request->getContent(), $appSecret);
        $providedHash = str_replace('sha256=', '', $signature);

        if (!hash_equals($expectedHash, $providedHash)) {
            Log::warning('WhatsApp Webhook: Invalid signature.', [
                'expected' => $expectedHash,
                'provided' => $providedHash,
            ]);
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        return $next($request);
    }
}
