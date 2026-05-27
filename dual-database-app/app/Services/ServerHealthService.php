<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Exception;

/**
 * Service for monitoring server health and availability.
 * 
 * This service checks the health status of both the current server
 * and the peer server, enabling health-aware server selection.
 * 
 * Requirements: 6.1, 6.2, 6.7
 */
class ServerHealthService
{
    protected ServerConfigService $configService;

    public function __construct(ServerConfigService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * Check the health status of the peer server.
     * 
     * @return array Health status with keys: status, response_time, error, checked_at
     */
    public function checkPeerHealth(): array
    {
        try {
            $peerUrl = $this->configService->getPeerServerUrl();
            return $this->ping($peerUrl);
        } catch (Exception $e) {
            return [
                'status' => 'offline',
                'response_time' => null,
                'error' => $e->getMessage(),
                'checked_at' => now()->toIso8601String(),
            ];
        }
    }

    /**
     * Get the health status of the current server.
     * 
     * @return array Health status with keys: status, server_id, timestamp
     */
    public function getCurrentHealth(): array
    {
        return [
            'status' => 'online',
            'server_id' => $this->configService->getServerId(),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    /**
     * Ping a server URL to check availability.
     * 
     * @param string $url Server URL to ping
     * @return array Health status with keys: status, response_time, error, checked_at
     */
    public function ping(string $url): array
    {
        $startTime = microtime(true);
        
        try {
            $response = Http::timeout(2)->get($url . '/api/health');
            
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);
            
            if ($response->successful()) {
                return [
                    'status' => 'online',
                    'response_time' => $responseTime,
                    'error' => null,
                    'checked_at' => now()->toIso8601String(),
                ];
            }
            
            return [
                'status' => 'offline',
                'response_time' => $responseTime,
                'error' => 'HTTP ' . $response->status(),
                'checked_at' => now()->toIso8601String(),
            ];
        } catch (Exception $e) {
            $responseTime = (int) ((microtime(true) - $startTime) * 1000);
            
            return [
                'status' => 'offline',
                'response_time' => $responseTime,
                'error' => $e->getMessage(),
                'checked_at' => now()->toIso8601String(),
            ];
        }
    }
}
