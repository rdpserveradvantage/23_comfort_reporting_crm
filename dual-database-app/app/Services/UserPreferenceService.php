<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;

/**
 * Service for managing user server preferences.
 * 
 * This service handles storing and retrieving user preferences
 * for server selection in a multi-server deployment.
 * 
 * Requirements: 7.1, 7.2, 7.3, 7.4
 */
class UserPreferenceService
{
    /**
     * Get the user's preferred server ID.
     * 
     * @param User $user
     * @return string|null Server ID ("21", "23") or null if not set
     */
    public function getPreferredServer(User $user): ?string
    {
        return $user->preferred_server;
    }

    /**
     * Set the user's preferred server ID.
     * 
     * @param User $user
     * @param string $serverId Server ID ("21" or "23")
     * @return void
     * @throws InvalidArgumentException If server ID is invalid
     */
    public function setPreferredServer(User $user, string $serverId): void
    {
        if (!in_array($serverId, ['21', '23'])) {
            throw new InvalidArgumentException(
                'Server ID must be either "21" or "23", got: ' . $serverId
            );
        }

        $user->preferred_server = $serverId;
        $user->last_server_access = $serverId;
        $user->last_server_access_at = now();
        $user->save();
    }

    /**
     * Clear the user's preferred server.
     * 
     * @param User $user
     * @return void
     */
    public function clearPreferredServer(User $user): void
    {
        $user->preferred_server = null;
        $user->save();
    }
}
