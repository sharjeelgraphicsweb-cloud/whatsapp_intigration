<?php

namespace App\Providers;

use App\Services\BarieAIService;
use App\Services\WhatsAppService;
use Illuminate\Support\ServiceProvider;

class WhatsAppServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        // Register WhatsAppService as singleton
        $this->app->singleton(WhatsAppService::class, function ($app) {
            return new WhatsAppService();
        });

        // Register BarieAIService as singleton
        $this->app->singleton(BarieAIService::class, function ($app) {
            return new BarieAIService();
        });

        // Merge WhatsApp config
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/whatsapp.php',
            'services.whatsapp'
        );
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Load WhatsApp routes
        $this->loadRoutesFrom(__DIR__ . '/../../routes/whatsapp.php');

        // Load migrations
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');

        // Publish config
        $this->publishes([
            __DIR__ . '/../../config/whatsapp.php' => config_path('whatsapp.php'),
        ], 'whatsapp-config');
    }
}
