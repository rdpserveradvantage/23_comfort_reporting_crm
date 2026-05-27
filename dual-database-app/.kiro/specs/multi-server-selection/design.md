# Design Document: Multi-Server Selection

## Overview

This feature enables a dual-server deployment architecture where the same Laravel + React application codebase runs on two servers (192.168.100.21:9000 and 192.168.100.23:9000) sharing a single PostgreSQL database. After authentication, users select which server instance to work with, and user data remains synchronized through the shared database. The design emphasizes environment-based configuration to enable easy deployment of identical codebases with only .env file changes.

### Key Design Principles

1. **Shared Database Architecture**: Both servers connect to the same PostgreSQL database, eliminating the need for complex data replication
2. **Environment-Driven Configuration**: Server identity and peer server information configured via .env variables
3. **Stateless Session Transfer**: Authentication tokens stored in shared database enable seamless cross-server navigation
4. **Health-Aware Selection**: Real-time server health checks prevent users from selecting unavailable servers
5. **Same Codebase Deployment**: Identical application code deployed to both servers with only environment configuration differences

## Architecture

### System Components

```
┌─────────────────────────────────────────────────────────────┐
│                    Shared PostgreSQL Database                │
│  ┌──────────┬──────────────┬────────────┬─────────────────┐ │
│  │  users   │  sessions    │  roles     │  permissions    │ │
│  │  (shared)│  (shared)    │  (shared)  │  (shared)       │ │
│  └──────────┴──────────────┴────────────┴─────────────────┘ │
└─────────────────────────────────────────────────────────────┘
         ▲                                    ▲
         │                                    │
         │ DB Connection                      │ DB Connection
         │                                    │
┌────────┴─────────────┐            ┌────────┴─────────────┐
│   Server 21          │            │   Server 23          │
│   192.168.100.21     │◄──────────►│   192.168.100.23     │
│                      │  HTTP API  │                      │
│  ┌────────────────┐  │            │  ┌────────────────┐  │
│  │ Laravel API    │  │            │  │ Laravel API    │  │
│  │ React Frontend │  │            │  │ React Frontend │  │
│  └────────────────┘  │            │  └────────────────┘  │
│                      │            │                      │
│  .env:               │            │  .env:               │
│  SERVER_ID=21        │            │  SERVER_ID=23        │
│  PEER_SERVER_URL=    │            │  PEER_SERVER_URL=    │
│    http://...23:9000 │            │    http://...21:9000 │
└──────────────────────┘            └──────────────────────┘
```

### Deployment Model

Both servers run identical application code with environment-specific configuration:

**Server 21 (.env)**
```
SERVER_ID=21
SERVER_NAME="Server 21"
SERVER_URL=http://192.168.100.21:9000
PEER_SERVER_URL=http://192.168.100.23:9000
PEER_SERVER_NAME="Server 23"
SESSION_DOMAIN=192.168.100
DB_HOST=<shared-postgres-host>
DB_DATABASE=comfort_reporting
```

**Server 23 (.env)**
```
SERVER_ID=23
SERVER_NAME="Server 23"
SERVER_URL=http://192.168.100.23:9000
PEER_SERVER_URL=http://192.168.100.21:9000
PEER_SERVER_NAME="Server 21"
SESSION_DOMAIN=192.168.100
DB_HOST=<shared-postgres-host>
DB_DATABASE=comfort_reporting
```

## Components and Interfaces

### Backend Components

#### 1. Environment Configuration Service

**Purpose**: Centralize environment variable access and validation

**Class**: `App\Services\ServerConfigService`

**Methods**:
- `getServerId(): string` - Returns current server ID (21 or 23)
- `getServerName(): string` - Returns current server display name
- `getServerUrl(): string` - Returns current server URL
- `getPeerServerUrl(): string` - Returns peer server URL
- `getPeerServerName(): string` - Returns peer server display name
- `validateConfig(): bool` - Validates all required environment variables are set
- `getConfig(): array` - Returns all server configuration as array

**Configuration Validation**: On application boot, validate required environment variables and throw descriptive exceptions if missing.

#### 2. Server Selection Controller

**Purpose**: Handle server selection page data and redirection logic

**Class**: `App\Http\Controllers\ServerSelectionController`

**Endpoints**:
- `GET /api/server/config` - Returns current server and peer server configuration
- `GET /api/server/health` - Returns health status of current and peer servers
- `POST /api/server/select` - Handles server selection and initiates redirect
- `POST /api/server/switch` - Handles server switching from dashboard

**Methods**:
- `getConfig()` - Returns server configuration for frontend
- `checkHealth()` - Checks health of both servers
- `selectServer(Request $request)` - Validates selection and returns redirect URL with auth token
- `switchServer(Request $request)` - Handles authenticated server switching

#### 3. Server Health Service

**Purpose**: Monitor server availability and health status

**Class**: `App\Services\ServerHealthService`

**Methods**:
- `checkPeerHealth(): array` - Pings peer server health endpoint, returns status and response time
- `getCurrentHealth(): array` - Returns current server health metrics
- `ping(string $url): bool` - Simple HTTP ping to check server availability

**Health Check Endpoint**: `GET /api/health` - Lightweight endpoint returning `{"status": "ok", "server_id": "21", "timestamp": "..."}`

#### 4. User Preference Service

**Purpose**: Manage user's preferred server selection

**Class**: `App\Services\UserPreferenceService`

**Methods**:
- `getPreferredServer(User $user): ?string` - Returns user's preferred server ID
- `setPreferredServer(User $user, string $serverId): void` - Stores user's server preference
- `clearPreferredServer(User $user): void` - Clears user's server preference

**Database**: Adds `preferred_server` column to `users` table (nullable, values: "21", "23", or NULL)

#### 5. Cross-Server Authentication Service

**Purpose**: Handle authentication token transfer between servers

**Class**: `App\Services\CrossServerAuthService`

**Methods**:
- `generateTransferToken(User $user): string` - Creates short-lived token for server transfer
- `validateTransferToken(string $token): ?User` - Validates transfer token and returns user
- `buildRedirectUrl(string $targetUrl, string $token): string` - Constructs redirect URL with token

**Token Strategy**: Use Laravel Sanctum tokens stored in shared database. Generate a short-lived (5 minute) transfer token that the target server validates.

### Frontend Components

#### 1. Server Selection Page

**Component**: `ServerSelectionPage.jsx`

**Purpose**: Display server options and handle user selection

**Features**:
- Fetches server configuration from `/api/server/config`
- Displays current server and peer server as selectable cards
- Shows real-time health status indicators (polling every 10 seconds)
- Disables selection for offline servers
- Highlights user's preferred server (if set)
- Handles server selection and redirect

**State Management**:
```javascript
{
  servers: {
    current: { id, name, url, status: 'online' },
    peer: { id, name, url, status: 'online' }
  },
  preferredServer: '21',
  loading: false,
  error: null
}
```

#### 2. Server Switcher Component

**Component**: `ServerSwitcher.jsx`

**Purpose**: Dropdown menu item for switching servers from dashboard

**Features**:
- Displays "Switch Server" option in user menu
- Shows current server indicator
- Redirects to server selection page when clicked
- Maintains authentication state

#### 3. Server Configuration Context

**Context**: `ServerConfigContext.jsx`

**Purpose**: Provide server configuration throughout the application

**Provides**:
- Current server information
- Peer server information
- Server health status
- Refresh methods

### Database Schema Changes

#### Users Table Migration

Add column to existing `users` table:

```sql
ALTER TABLE users ADD COLUMN preferred_server VARCHAR(10) NULL;
ALTER TABLE users ADD COLUMN last_server_access VARCHAR(10) NULL;
ALTER TABLE users ADD COLUMN last_server_access_at TIMESTAMP NULL;
```

**Columns**:
- `preferred_server`: User's preferred server ("21", "23", or NULL)
- `last_server_access`: Last server the user accessed
- `last_server_access_at`: Timestamp of last server access

#### Server Transfer Tokens Table

Create new table for short-lived transfer tokens:

```sql
CREATE TABLE server_transfer_tokens (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token VARCHAR(255) NOT NULL UNIQUE,
    source_server VARCHAR(10) NOT NULL,
    target_server VARCHAR(10) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    used_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_transfer_tokens_token ON server_transfer_tokens(token);
CREATE INDEX idx_transfer_tokens_expires ON server_transfer_tokens(expires_at);
```

**Purpose**: Track server transfer tokens to prevent reuse and enable auditing

## Data Models

### ServerConfig Model

**Purpose**: Value object representing server configuration

```php
class ServerConfig
{
    public string $id;           // "21" or "23"
    public string $name;         // "Server 21"
    public string $url;          // "http://192.168.100.21:9000"
    public string $peerUrl;      // "http://192.168.100.23:9000"
    public string $peerName;     // "Server 23"
    public string $peerId;       // "23"
}
```

### ServerHealth Model

**Purpose**: Value object representing server health status

```php
class ServerHealth
{
    public string $serverId;
    public string $status;       // "online", "offline", "degraded"
    public ?int $responseTime;   // milliseconds
    public ?string $error;
    public string $checkedAt;    // ISO 8601 timestamp
}
```

### ServerTransferToken Model

**Purpose**: Eloquent model for server_transfer_tokens table

```php
class ServerTransferToken extends Model
{
    protected $fillable = [
        'user_id', 'token', 'source_server', 
        'target_server', 'expires_at', 'used_at'
    ];
    
    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
    
    public function user(): BelongsTo;
    public function isExpired(): bool;
    public function isUsed(): bool;
    public function markAsUsed(): void;
}
```

## Correctness Properties


*A property is a characteristic or behavior that should hold true across all valid executions of a system—essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: Environment Configuration Loading

*For any* valid server deployment with required environment variables (SERVER_ID, SERVER_NAME, SERVER_URL, PEER_SERVER_URL, PEER_SERVER_NAME), the system should correctly load and provide access to all configuration values through the ServerConfigService.

**Validates: Requirements 1.1, 1.2, 1.4, 2.7**

### Property 2: Configuration Validation

*For any* deployment missing one or more required environment variables, the system should throw a descriptive error message indicating which variables are missing.

**Validates: Requirements 1.5**

### Property 3: Server Selection UI Rendering

*For any* valid server configuration, the server selection page should display both the current server name and peer server name exactly as specified in the environment variables.

**Validates: Requirements 2.2, 2.3**

### Property 4: Health Status Display Consistency

*For any* server health check result (online/offline), the UI status indicator should accurately reflect the health check outcome.

**Validates: Requirements 2.5, 6.3, 6.4**

### Property 5: Peer Server URL Usage

*For any* API call to the peer server (health checks, sync notifications), the system should use the PEER_SERVER_URL from environment configuration.

**Validates: Requirements 3.4, 6.2**

### Property 6: Sync Source Flag Inclusion

*For any* sync request sent to the peer server, the request should include a sync_source flag identifying the originating server to prevent infinite loops.

**Validates: Requirements 3.5**

### Property 7: Change Notification

*For any* user record modification (create, update, deactivate), the system should send a notification to the peer server via the configured PEER_SERVER_URL.

**Validates: Requirements 3.7**

### Property 8: Authentication Token Creation and Validity

*For any* successful user login, the system should create a valid authentication token that is accepted by both the current server and the peer server.

**Validates: Requirements 4.1, 4.2**

### Property 9: Token Transfer in Redirects

*For any* server selection or switch operation, the redirect URL should include the authentication token as a secure parameter.

**Validates: Requirements 4.3**

### Property 10: Session Persistence Across Servers

*For any* authenticated user switching servers, the user's session data (user ID, roles, permissions) should remain intact after the switch.

**Validates: Requirements 4.4**

### Property 11: Global Session Invalidation

*For any* user logout operation on either server, the authentication token should be invalidated in the shared database and rejected by both servers.

**Validates: Requirements 4.5**

### Property 12: Session Domain Configuration

*For any* server deployment, the SESSION_DOMAIN configuration should be set to enable cookie sharing between both servers (e.g., "192.168.100").

**Validates: Requirements 4.6**

### Property 13: Transaction Atomicity

*For any* user record modification, the operation should be wrapped in a database transaction ensuring ACID compliance (all changes commit together or all roll back).

**Validates: Requirements 5.3**

### Property 14: Concurrent Modification Safety

*For any* two concurrent user modifications from different servers, the system should use database locks to prevent data corruption and ensure the last write wins.

**Validates: Requirements 5.4, 8.6**

### Property 15: Modification Audit Logging

*For any* user record modification, the system should log the change with the server_id indicating which server performed the modification.

**Validates: Requirements 5.5**

### Property 16: Database Connection Error Handling

*For any* database connection failure, the system should display a clear error message indicating the connection issue.

**Validates: Requirements 5.6**

### Property 17: Graceful Degradation

*For any* scenario where the peer server is offline, the current server should remain fully accessible and functional.

**Validates: Requirements 6.6**

### Property 18: User Preference Persistence

*For any* user server selection, the system should store the preference in the user's profile, retrieve it on subsequent logins as the default option, and allow the user to change it at any time.

**Validates: Requirements 7.1, 7.2, 7.3**

### Property 19: Preference Field Validation

*For any* attempt to set the preferred_server field, the system should only accept valid values ("21", "23", or NULL) and reject invalid values.

**Validates: Requirements 7.4**

### Property 20: Authentication Persistence During Switch

*For any* authenticated user using the "Switch Server" feature, the user's authentication should remain valid throughout the switch operation.

**Validates: Requirements 8.3**

### Property 21: Switch Redirect URL

*For any* server switch operation, the system should redirect to the PEER_SERVER_URL configured in the environment.

**Validates: Requirements 8.5**

### Property 22: Conflict Metadata Tracking

*For any* user record modification, the system should update conflict resolution metadata (last_modified_by_server, last_modified_at) in the user record.

**Validates: Requirements 8.9**

### Property 23: Conflict Logging

*For any* sync conflict (concurrent modifications from both servers), the system should log the conflict with timestamps, server origins, and notify administrators via system logs.

**Validates: Requirements 8.7, 8.8**

### Property 24: Sync Operation Retry Queue

*For any* failed sync operation to the peer server (from either server), the system should queue the operation for retry.

**Validates: Requirements 9.1, 9.2**

### Property 25: Retry with Exponential Backoff

*For any* queued sync operation, the system should retry up to 3 times with exponential backoff between attempts.

**Validates: Requirements 9.3**

### Property 26: Retry Exhaustion Logging

*For any* sync operation that fails after 3 retry attempts, the system should log the failure with details and alert administrators.

**Validates: Requirements 9.4**

### Property 27: Queue Processing on Connectivity Restoration

*For any* queued sync operations, when network connectivity to the peer server is restored, the system should automatically process all queued operations.

**Validates: Requirements 9.5**

### Property 28: Token-Based Authentication

*For any* cross-server communication, the system should use Laravel Sanctum token-based authentication.

**Validates: Requirements 10.1**

### Property 29: Token Validation

*For any* incoming request with an authentication token, the system should validate the token before allowing access, rejecting invalid or expired tokens.

**Validates: Requirements 10.2**

### Property 30: CSRF Protection

*For any* server selection or switching operation, the system should require and validate a CSRF token.

**Validates: Requirements 10.4**

### Property 31: Authentication Audit Logging

*For any* cross-server authentication attempt (successful or failed), the system should log the attempt with timestamp, user ID, source server, and outcome.

**Validates: Requirements 10.5**

## Error Handling

### Configuration Errors

**Missing Environment Variables**:
- On application boot, validate all required environment variables
- Throw `ConfigurationException` with clear message listing missing variables
- Prevent application startup if critical configuration is missing

**Invalid Server ID**:
- Validate SERVER_ID is either "21" or "23"
- Throw `ConfigurationException` if invalid value provided

### Network Errors

**Peer Server Unreachable**:
- Catch connection timeouts and network errors when calling peer server
- Log error with details (URL, error message, timestamp)
- Queue sync operations for retry
- Display "Server Unavailable" status in UI
- Allow current server to continue operating

**Health Check Failures**:
- Set peer server status to "offline" on health check failure
- Disable peer server selection button in UI
- Continue polling health checks to detect recovery
- Log health check failures for monitoring

### Database Errors

**Connection Failures**:
- Catch database connection exceptions
- Display user-friendly error message: "Database connection failed. Please contact support."
- Log detailed error for administrators
- Prevent application from starting if database is unreachable

**Transaction Failures**:
- Wrap all user modifications in database transactions
- Roll back on any error
- Log transaction failures with details
- Return error response to client with appropriate HTTP status code

**Concurrent Modification Conflicts**:
- Use database row-level locking for user updates
- Implement "last write wins" strategy
- Log conflicts with both server IDs and timestamps
- Update conflict metadata in user record

### Authentication Errors

**Invalid Transfer Token**:
- Validate token exists and is not expired
- Validate token has not been used
- Return 401 Unauthorized if token is invalid
- Redirect to login page with error message

**Token Expiration**:
- Set transfer tokens to expire after 5 minutes
- Clean up expired tokens periodically (daily cron job)
- Display "Session expired, please log in again" message

**Cross-Server Authentication Failure**:
- Log authentication failures with details
- Return 401 Unauthorized
- Clear any invalid session data
- Redirect to login page

### Sync Errors

**Retry Queue Exhaustion**:
- After 3 failed retry attempts, mark operation as failed
- Log failure with full details (user ID, operation type, error messages)
- Send alert to administrators (log entry with ERROR level)
- Store failed operation for manual review

**Sync Loop Detection**:
- Check sync_source flag on incoming sync requests
- Reject requests that originated from current server
- Log loop detection attempts
- Return 400 Bad Request with error message

## Testing Strategy

### Unit Tests

Unit tests will verify specific examples, edge cases, and error conditions:

**Configuration Service Tests**:
- Test loading valid configuration
- Test missing environment variables throw exceptions
- Test invalid SERVER_ID values throw exceptions
- Test configuration validation logic

**Server Health Service Tests**:
- Test health check with online server
- Test health check with offline server
- Test health check timeout handling
- Test health check response parsing

**User Preference Service Tests**:
- Test storing user preference
- Test retrieving user preference
- Test clearing user preference
- Test invalid preference values are rejected

**Cross-Server Auth Service Tests**:
- Test transfer token generation
- Test transfer token validation
- Test expired token rejection
- Test used token rejection
- Test redirect URL construction

**Sync Queue Service Tests**:
- Test queuing failed operations
- Test retry with exponential backoff
- Test retry exhaustion
- Test queue processing on connectivity restoration

### Property-Based Tests

Property-based tests will verify universal properties across all inputs using a PHP property testing library (e.g., Eris or PHPUnit with data providers generating random inputs). Each test will run a minimum of 100 iterations.

**Property Test Configuration**:
- Minimum 100 iterations per property test
- Use random data generators for user data, server IDs, tokens, timestamps
- Tag each test with feature name and property number

**Test Tags Format**:
```php
/**
 * @test
 * Feature: multi-server-selection, Property 1: Environment Configuration Loading
 */
```

**Property Tests to Implement**:

1. **Configuration Loading Property** (Property 1)
   - Generate random valid configurations
   - Verify all values are correctly loaded

2. **Configuration Validation Property** (Property 2)
   - Generate configurations with random missing variables
   - Verify appropriate errors are thrown

3. **Health Status Display Property** (Property 4)
   - Generate random health check results
   - Verify UI status matches health check outcome

4. **Token Validity Property** (Property 8)
   - Generate random user logins
   - Verify tokens work on both servers

5. **Session Persistence Property** (Property 10)
   - Generate random user sessions
   - Verify session data survives server switches

6. **Transaction Atomicity Property** (Property 13)
   - Generate random user modifications
   - Verify all-or-nothing transaction behavior

7. **Concurrent Modification Property** (Property 14)
   - Generate random concurrent modifications
   - Verify last write wins and no corruption

8. **Preference Persistence Property** (Property 18)
   - Generate random preference selections
   - Verify store, retrieve, and update cycle

9. **Retry Queue Property** (Property 24, 25)
   - Generate random sync failures
   - Verify queuing and retry behavior

10. **Token Validation Property** (Property 29)
    - Generate random valid and invalid tokens
    - Verify correct acceptance/rejection

### Integration Tests

Integration tests will verify end-to-end flows across multiple components:

**Server Selection Flow**:
- User logs in → sees server selection page → selects server → redirects with auth token → lands on dashboard

**Server Switching Flow**:
- User on dashboard → clicks switch server → sees selection page → selects peer server → redirects → maintains auth

**User Sync Flow** (with shared database):
- Create user on Server 21 → verify immediately visible on Server 23
- Update user on Server 23 → verify immediately visible on Server 21

**Health Check Flow**:
- Stop peer server → verify status shows offline → verify button disabled
- Start peer server → verify status shows online → verify button enabled

**Retry Queue Flow**:
- Disconnect peer server → perform user modification → verify queued
- Reconnect peer server → verify queue processes automatically

### Manual Testing Checklist

**Deployment Testing**:
- [ ] Deploy same codebase to both servers
- [ ] Update .env files with server-specific configuration
- [ ] Verify both servers start successfully
- [ ] Verify both servers connect to shared database

**Server Selection Testing**:
- [ ] Log in and verify server selection page appears
- [ ] Verify both servers are displayed with correct names
- [ ] Verify health status indicators are accurate
- [ ] Select Server 21 and verify redirect
- [ ] Select Server 23 and verify redirect

**Cross-Server Authentication Testing**:
- [ ] Log in on Server 21
- [ ] Switch to Server 23
- [ ] Verify authentication persists
- [ ] Verify user data is accessible
- [ ] Log out on Server 23
- [ ] Verify cannot access Server 21 without re-login

**User Sync Testing** (with shared database):
- [ ] Create user on Server 21
- [ ] Verify user appears immediately on Server 23
- [ ] Update user on Server 23
- [ ] Verify update appears immediately on Server 21
- [ ] Deactivate user on Server 21
- [ ] Verify deactivation appears immediately on Server 23

**Error Handling Testing**:
- [ ] Stop peer server and verify graceful degradation
- [ ] Verify current server remains accessible
- [ ] Verify offline status is displayed
- [ ] Restart peer server and verify recovery
- [ ] Disconnect database and verify error messages
- [ ] Use expired token and verify rejection

