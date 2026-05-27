<?php

namespace App\Services;

use App\Models\User;
use App\Models\ServerTransferToken;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Exception;

/**
 * Service for handling cross-server authentication.
 * 
 * This service manages the creation and validation of transfer tokens
 * that enable seamless authentication when users switch between servers.
 * 
 * Requirements: 4.1, 4.2, 4.3
 */
class CrossServerAuthService
{
    protected ServerConfigService $configService;

    public function __construct(ServerConfigService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * Generate a transfer token for cross-server authentication.
     * 
     * @param User $user
     * @param string $targetServerId Target server ID ("21" or "23")
     * @return string Transfer token
     */
    public function generateTransferToken(User $user, string $targetServerId): string
    {
        $token = Str::random(64);
        
        ServerTransferToken::create([
            'user_id' => $user->id,
            'token' => $token,
            'source_server' => $this->configService->getServerId(),
            'target_server' => $targetServerId,
            'expires_at' => Carbon::now()->addMinutes(5),
        ]);

        return $token;
    }

    /**
     * Validate a transfer token and return the associated user.
     * 
     * @param string $token Transfer token
     * @return User|null User if token is valid, null otherwise
     */
    public function validateTransferToken(string $token): ?User
    {
        $transferToken = ServerTransferToken::where('token', $token)
            ->with('user')
            ->first();

        if (!$transferToken) {
            return null;
        }

        // Check if token is expired
        if ($transferToken->isExpired()) {
            return null;
        }

        // Check if token has already been used
        if ($transferToken->isUsed()) {
            return null;
        }

        // Check if token is for the current server
        $currentServerId = $this->configService->getServerId();
        if ($transferToken->target_server !== $currentServerId) {
            return null;
        }

        // Mark token as used
        $transferToken->markAsUsed();

        return $transferToken->user;
    }

    /**
     * Build a redirect URL with transfer token.
     * 
     * @param string $targetUrl Target server URL
     * @param string $token Transfer token
     * @param string|null $path Optional path to append to URL
     * @return string Complete redirect URL with token
     */
    public function buildRedirectUrl(string $targetUrl, string $token, ?string $path = null): string
    {
        // Remove trailing slash from target URL
        $targetUrl = rtrim($targetUrl, '/');
        
        // Add path if provided
        if ($path) {
            $path = ltrim($path, '/');
            $targetUrl .= '/' . $path;
        }
        
        // Add token as query parameter
        $separator = parse_url($targetUrl, PHP_URL_QUERY) ? '&' : '?';
        
        return $targetUrl . $separator . 'transfer_token=' . urlencode($token);
    }

    /**
     * Clean up expired transfer tokens.
     * 
     * This method should be called periodically (e.g., daily cron job)
     * to remove expired tokens from the database.
     * 
     * @return int Number of tokens deleted
     */
    public function cleanupExpiredTokens(): int
    {
        return ServerTransferToken::where('expires_at', '<', Carbon::now())
            ->delete();
    }
}
