<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class WhatsAppRateLimit
{
    /**
     * Rate limit incoming WhatsApp messages per phone number.
     * Prevents abuse and controls API costs.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only apply to POST webhook requests (incoming messages)
        if (!$request->isMethod('POST')) {
            return $next($request);
        }

        $data = $request->json()->all();

        // Extract sender phone from webhook payload
        $senderPhone = $this->extractSenderPhone($data);

        if (!$senderPhone) {
            return $next($request);
        }

        $key = 'whatsapp_rate_limit:' . $senderPhone;

        // Allow 30 messages per minute per phone number
        $maxAttempts = config('services.whatsapp.rate_limit_per_minute', 30);

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return response()->json([
                'error' => 'Rate limit exceeded'
            ], 429);
        }

        RateLimiter::hit($key, 60); // decay in 60 seconds

        return $next($request);
    }

    /**
     * Extract sender phone number from the Meta webhook payload.
     */
    private function extractSenderPhone(array $data): ?string
    {
        try {
            return $data['entry'][0]['changes'][0]['value']['messages'][0]['from'] ?? null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
