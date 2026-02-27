<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WhatsAppIntegration;

class WhatsAppIntegrationSeeder extends Seeder
{
    /**
     * Seed whatsapp integrations for testing.
     *
     * We insert a couple of dummy "companies" to make it easy when
     * hitting the API with `?company_id=`.  The records use the same
     * fields that the real connection flow populates so the
     * generate-link/status endpoints behave normally.
     */
    public function run(): void
    {
        // wipe any existing test documents to avoid duplicates
        WhatsAppIntegration::where('company_id', 'like', 'seed_%')->delete();

        $now = now();

        foreach (['seed_company_1', 'seed_company_2'] as $companyId) {
            WhatsAppIntegration::create([
                'company_id'            => $companyId,
                'user_id'               => null,
                'type'                  => 'whatsapp',
                'access_token'          => encrypt('dummy_token_' . $companyId),
                'phone_number_id'       => '0000' . rand(100, 999),
                'waba_id'               => 'waba_' . rand(1000, 9999),
                'business_portfolio_id' => null,
                'display_phone_number'  => '1234567890',
                'webhook_verify_token'  => WhatsAppIntegration::generateVerifyToken(),
                'status'                => 'connected',
                'token_expires_at'      => $now->clone()->addDays(60),
                'connected_at'          => $now,
                'disconnected_at'       => null,
                'meta_app_id'           => config('services.whatsapp.app_id'),
                'permissions'           => [
                    'whatsapp_business_management',
                    'whatsapp_business_messaging',
                ],
            ]);
        }
    }
}
