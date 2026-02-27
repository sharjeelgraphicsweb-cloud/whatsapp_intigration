<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for Meta WhatsApp Business Cloud API integration.
    | All sensitive values should be stored in your .env file.
    |
    */

    // Meta App credentials
    'app_id'     => env('WHATSAPP_APP_ID', ''),
    'app_secret' => env('WHATSAPP_APP_SECRET', ''),

    // Graph API version
    'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),

    // Webhook verification token (you define this, must match Meta dashboard)
    'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN', ''),

    // Facebook Login for Business Configuration ID (for Embedded Signup)
    'config_id' => env('WHATSAPP_CONFIG_ID', ''),

    // OAuth redirect URI (for server-side redirect flow)
    'redirect_uri' => env('WHATSAPP_REDIRECT_URI', ''),

    // Two-step verification PIN (for phone number registration)
    'two_step_pin' => env('WHATSAPP_TWO_STEP_PIN', '123456'),

    // Rate limiting
    'rate_limit_per_minute' => env('WHATSAPP_RATE_LIMIT_PER_MINUTE', 30),

    /*
    |--------------------------------------------------------------------------
    | Barie AI Engine Configuration
    |--------------------------------------------------------------------------
    */

    'barie' => [
        'ai_engine_url'    => env('BARIE_AI_ENGINE_URL', 'https://api.barie.ai'),
        'api_key'          => env('BARIE_API_KEY', ''),
        'fallback_message' => env(
            'BARIE_FALLBACK_MESSAGE',
            'I apologize, but I am unable to process your request at the moment. Please try again later.'
        ),
    ],

];
