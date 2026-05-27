<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\ServerConfigService;
use Illuminate\Support\Facades\Log;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Validate multi-server configuration on application boot
        // Requirements: 1.5
        try {
            $serverConfig = new ServerConfigService();
            $serverConfig->validateConfig();
            
            Log::info('Multi-server configuration validated successfully', [
                'server_id' => $serverConfig->getServerId(),
                'server_name' => $serverConfig->getServerName(),
            ]);
        } catch (\Exception $e) {
            // Log the configuration error
            Log::error('Multi-server configuration validation failed: ' . $e->getMessage());
            
            // In production, we might want to prevent the application from starting
            // For now, we'll just log the error to allow development without full config
            if (app()->environment('production')) {
                throw $e;
            }
        }
    }
}
