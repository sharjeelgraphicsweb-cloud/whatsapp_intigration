<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\WhatsAppIntegration;
use Symfony\Component\HttpFoundation\Response;

class ValidateIntegrationOwnership
{
    /**
     * Ensure the authenticated user/company owns the WhatsApp integration
     * they are trying to access or modify.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        // Get company_id from the authenticated user
        // Adjust this based on your auth structure
        $companyId = $user->company_id ?? $user->id;

        $integrationId = $request->route('integrationId')
            ?? $request->input('integration_id');

        if ($integrationId) {
            $integration = WhatsAppIntegration::find($integrationId);

            if (!$integration || $integration->company_id !== $companyId) {
                return response()->json([
                    'error' => 'You do not have access to this integration.'
                ], 403);
            }

            // Attach integration to request for downstream use
            $request->merge(['whatsapp_integration' => $integration]);
        }

        // Attach company_id to request for downstream use
        $request->merge(['company_id' => $companyId]);

        return $next($request);
    }
}
