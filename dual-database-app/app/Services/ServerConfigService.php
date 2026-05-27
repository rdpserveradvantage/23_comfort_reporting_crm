<?php

namespace App\Services;

use Exception;

/**
 * Service for managing server configuration in a multi-server deployment.
 * 
 * This service centralizes access to environment-based server configuration,
 * enabling the same codebase to run on multiple servers with different identities.
 * 
 * Requirements: 1.1, 1.2, 1.4, 1.5
 */
class ServerConfigService
{
    /**
     * Get the current server ID.
     * 
     * @return string Server ID ("21" or "23")
     * @throws Exception If SERVER_ID is not configured
     */
    public function getServerId(): string
    {
        $serverId = env('SERVER_ID');
        
        if (empty($serverId)) {
            throw new Exception('SERVER_ID environment variable is not configured');
        }
        
        return (string) $serverId;
    }

    /**
     * Get the current server display name.
     * 
     * @return string Server display name (e.g., "Server 21")
     * @throws Exception If SERVER_NAME is not configured
     */
    public function getServerName(): string
    {
        $serverName = env('SERVER_NAME');
        
        if (empty($serverName)) {
            throw new Exception('SERVER_NAME environment variable is not configured');
        }
        
        return (string) $serverName;
    }

    /**
     * Get the current server URL.
     * 
     * @return string Server URL (e.g., "http://192.168.100.21:9000")
     * @throws Exception If SERVER_URL is not configured
     */
    public function getServerUrl(): string
    {
        $serverUrl = env('SERVER_URL');
        
        if (empty($serverUrl)) {
            throw new Exception('SERVER_URL environment variable is not configured');
        }
        
        return (string) $serverUrl;
    }

    /**
     * Get the peer server URL.
     * 
     * @return string Peer server URL (e.g., "http://192.168.100.23:9000")
     * @throws Exception If PEER_SERVER_URL is not configured
     */
    public function getPeerServerUrl(): string
    {
        $peerServerUrl = env('PEER_SERVER_URL');
        
        if (empty($peerServerUrl)) {
            throw new Exception('PEER_SERVER_URL environment variable is not configured');
        }
        
        return (string) $peerServerUrl;
    }

    /**
     * Get the peer server display name.
     * 
     * @return string Peer server display name (e.g., "Server 23")
     * @throws Exception If PEER_SERVER_NAME is not configured
     */
    public function getPeerServerName(): string
    {
        $peerServerName = env('PEER_SERVER_NAME');
        
        if (empty($peerServerName)) {
            throw new Exception('PEER_SERVER_NAME environment variable is not configured');
        }
        
        return (string) $peerServerName;
    }

    /**
     * Validate all required server configuration variables.
     * 
     * @return bool True if all configuration is valid
     * @throws Exception If any required configuration is missing or invalid
     */
    public function validateConfig(): bool
    {
        $requiredVars = [
            'SERVER_ID',
            'SERVER_NAME',
            'SERVER_URL',
            'PEER_SERVER_URL',
            'PEER_SERVER_NAME'
        ];
        
        $missing = [];
        
        foreach ($requiredVars as $var) {
            if (empty(env($var))) {
                $missing[] = $var;
            }
        }
        
        if (!empty($missing)) {
            throw new Exception(
                'Missing required server configuration variables: ' . 
                implode(', ', $missing)
            );
        }
        
        // Validate SERVER_ID is either "21" or "23"
        $serverId = $this->getServerId();
        if (!in_array($serverId, ['21', '23'])) {
            throw new Exception(
                'SERVER_ID must be either "21" or "23", got: ' . $serverId
            );
        }
        
        return true;
    }

    /**
     * Get all server configuration as an array.
     * 
     * @return array Server configuration
     * @throws Exception If configuration is invalid
     */
    public function getConfig(): array
    {
        $this->validateConfig();
        
        return [
            'server_id' => $this->getServerId(),
            'server_name' => $this->getServerName(),
            'server_url' => $this->getServerUrl(),
            'peer_server_url' => $this->getPeerServerUrl(),
            'peer_server_name' => $this->getPeerServerName(),
            'peer_server_id' => $this->getServerId() === '21' ? '23' : '21',
        ];
    }
}
