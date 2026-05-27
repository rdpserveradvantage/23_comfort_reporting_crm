# Implementation Plan: Multi-Server Selection

## Overview

This implementation plan breaks down the multi-server selection feature into discrete coding tasks. The approach follows an incremental development strategy: environment configuration → database schema → backend services → frontend components → integration → testing. Each task builds on previous work, with checkpoints to ensure stability before proceeding.

## Tasks

- [x] 1. Set up environment configuration infrastructure
  - Add new environment variables to `.env.example`: SERVER_ID, SERVER_NAME, SERVER_URL, PEER_SERVER_URL, PEER_SERVER_NAME, SESSION_DOMAIN
  - Create `app/Services/ServerConfigService.php` with methods to load and validate configuration
  - Add configuration validation to `app/Providers/AppServiceProvider.php` boot method
  - Update `config/app.php` to include server configuration section
  - _Requirements: 1.1, 1.2, 1.4, 1.5_

- [ ]* 1.1 Write property test for environment configuration loading
  - **Property 1: Environment Configuration Loading**
  - **Validates: Requirements 1.1, 1.2, 1.4, 2.7**

- [ ]* 1.2 Write property test for configuration validation
  - **Property 2: Configuration Validation**
  - **Validates: Requirements 1.5**

- [x] 2. Create database schema for user preferences and transfer tokens
  - [x] 2.1 Create migration to add preference fields to users table
    - Add columns: `preferred_server`, `last_server_access`, `last_server_access_at`
    - _Requirements: 7.4_

  - [x] 2.2 Create migration for server_transfer_tokens table
    - Create table with columns: id, user_id, token, source_server, target_server, expires_at, used_at, created_at
    - Add indexes on token and expires_at columns
    - Add foreign key constraint to users table
    - _Requirements: 4.3_

  - [x] 2.3 Create ServerTransferToken Eloquent model
    - Define fillable fields, casts, and relationships
    - Add methods: isExpired(), isUsed(), markAsUsed()
    - _Requirements: 4.3_

  - [x] 2.4 Update User model
    - Add preferred_server, last_server_access, last_server_access_at to fillable
    - Add relationship to ServerTransferToken
    - _Requirements: 7.4_

- [ ]* 2.5 Write property test for preference field validation
  - **Property 19: Preference Field Validation**
  - **Validates: Requirements 7.4**

- [x] 3. Implement backend services for server management
  - [x] 3.1 Implement ServerConfigService
    - Create methods: getServerId(), getServerName(), getServerUrl(), getPeerServerUrl(), getPeerServerName(), validateConfig(), getConfig()
    - Add exception handling for missing configuration
    - _Requirements: 1.1, 1.2, 1.4, 1.5_

  - [x] 3.2 Implement ServerHealthService
    - Create methods: checkPeerHealth(), getCurrentHealth(), ping()
    - Add timeout handling (2 second timeout)
    - Return health status with response time
    - _Requirements: 6.1, 6.2, 6.7_

  - [x] 3.3 Implement UserPreferenceService
    - Create methods: getPreferredServer(), setPreferredServer(), clearPreferredServer()
    - Add validation for server ID values
    - _Requirements: 7.1, 7.2, 7.3, 7.4_

  - [x] 3.4 Implement CrossServerAuthService
    - Create methods: generateTransferToken(), validateTransferToken(), buildRedirectUrl()
    - Set token expiration to 5 minutes
    - Add token cleanup logic
    - _Requirements: 4.1, 4.2, 4.3_

- [ ]* 3.5 Write unit tests for ServerConfigService
  - Test valid configuration loading
  - Test missing environment variables
  - Test invalid SERVER_ID values
  - _Requirements: 1.1, 1.2, 1.4, 1.5_

- [ ]* 3.6 Write unit tests for ServerHealthService
  - Test health check with online server
  - Test health check with offline server
  - Test timeout handling
  - _Requirements: 6.1, 6.2_

- [ ]* 3.7 Write unit tests for UserPreferenceService
  - Test storing, retrieving, and clearing preferences
  - Test invalid preference value rejection
  - _Requirements: 7.1, 7.2, 7.3, 7.4_

- [ ]* 3.8 Write unit tests for CrossServerAuthService
  - Test token generation and validation
  - Test expired token rejection
  - Test used token rejection
  - _Requirements: 4.1, 4.2, 4.3_

- [x] 4. Checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 5. Create API endpoints for server selection and management
  - [ ] 5.1 Create ServerSelectionController
    - Implement getConfig() method - returns current and peer server configuration
    - Implement checkHealth() method - returns health status of both servers
    - Implement selectServer() method - handles server selection and generates redirect URL with transfer token
    - Implement switchServer() method - handles server switching from dashboard
    - _Requirements: 2.1, 2.2, 2.3, 2.4, 2.5, 6.1, 6.3, 6.4, 8.2, 8.5_

  - [ ] 5.2 Add API routes for server selection
    - GET /api/server/config - public route (requires auth)
    - GET /api/server/health - public route (no auth required)
    - POST /api/server/select - requires auth
    - POST /api/server/switch - requires auth
    - _Requirements: 2.1, 6.1, 8.2_

  - [ ] 5.3 Create health check endpoint
    - GET /api/health - lightweight endpoint returning server status
    - Return: status, server_id, timestamp
    - _Requirements: 6.1, 6.7_

- [ ]* 5.4 Write property test for peer server URL usage
  - **Property 5: Peer Server URL Usage**
  - **Validates: Requirements 3.4, 6.2**

- [ ]* 5.5 Write property test for health status display consistency
  - **Property 4: Health Status Display Consistency**
  - **Validates: Requirements 2.5, 6.3, 6.4**

- [ ] 6. Implement authentication token transfer mechanism
  - [ ] 6.1 Add token transfer logic to AuthController
    - Modify login response to include server selection redirect
    - Add method to handle incoming transfer tokens
    - Validate and authenticate users with transfer tokens
    - _Requirements: 4.1, 4.2, 4.3, 4.4_

  - [ ] 6.2 Update session configuration
    - Set SESSION_DOMAIN in config/session.php to use environment variable
    - Ensure session cookies are shared across both servers
    - _Requirements: 4.6_

  - [ ] 6.3 Implement logout synchronization
    - Update logout to invalidate tokens in shared database
    - Ensure logout works from either server
    - _Requirements: 4.5_

- [ ]* 6.4 Write property test for authentication token validity
  - **Property 8: Authentication Token Creation and Validity**
  - **Validates: Requirements 4.1, 4.2**

- [ ]* 6.5 Write property test for token transfer in redirects
  - **Property 9: Token Transfer in Redirects**
  - **Validates: Requirements 4.3**

- [ ]* 6.6 Write property test for session persistence
  - **Property 10: Session Persistence Across Servers**
  - **Validates: Requirements 4.4**

- [ ]* 6.7 Write property test for global session invalidation
  - **Property 11: Global Session Invalidation**
  - **Validates: Requirements 4.5**

- [ ] 7. Checkpoint - Ensure authentication tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 8. Create frontend server selection page
  - [ ] 8.1 Create ServerSelectionPage component
    - Create `resources/js/pages/ServerSelectionPage.jsx`
    - Fetch server configuration from /api/server/config
    - Display current server and peer server as selectable cards
    - Show server names, URLs, and status indicators
    - Implement server selection handler
    - _Requirements: 2.1, 2.2, 2.3, 2.4, 2.5_

  - [ ] 8.2 Add health status polling
    - Poll /api/server/health every 10 seconds
    - Update server status indicators in real-time
    - Disable selection button for offline servers
    - _Requirements: 6.1, 6.3, 6.4, 6.5_

  - [ ] 8.3 Implement server selection logic
    - Handle server card click
    - Call /api/server/select endpoint
    - Redirect to selected server URL with transfer token
    - _Requirements: 2.4, 4.3_

  - [ ] 8.4 Add preferred server highlighting
    - Fetch user's preferred server from API
    - Highlight preferred server card
    - Show "Last Selected" badge
    - _Requirements: 7.2_

- [ ]* 8.5 Write property test for server selection UI rendering
  - **Property 3: Server Selection UI Rendering**
  - **Validates: Requirements 2.2, 2.3**

- [ ] 9. Create server switcher component for dashboard
  - [ ] 9.1 Create ServerSwitcher component
    - Create `resources/js/components/ServerSwitcher.jsx`
    - Add "Switch Server" option to user dropdown menu
    - Show current server indicator
    - Handle switch server click
    - _Requirements: 8.1, 8.2_

  - [ ] 9.2 Integrate ServerSwitcher into DashboardLayout
    - Add ServerSwitcher to user menu in DashboardLayout
    - Pass current server information as props
    - _Requirements: 8.1_

  - [ ] 9.3 Implement server switch logic
    - Call /api/server/switch endpoint
    - Redirect to peer server with transfer token
    - Maintain authentication state
    - _Requirements: 8.2, 8.3, 8.5_

- [ ]* 9.4 Write property test for authentication persistence during switch
  - **Property 20: Authentication Persistence During Switch**
  - **Validates: Requirements 8.3**

- [ ]* 9.5 Write property test for switch redirect URL
  - **Property 21: Switch Redirect URL**
  - **Validates: Requirements 8.5**

- [ ] 10. Create server configuration context
  - [ ] 10.1 Create ServerConfigContext
    - Create `resources/js/contexts/ServerConfigContext.jsx`
    - Provide server configuration throughout app
    - Include methods to refresh configuration
    - _Requirements: 2.2, 2.3_

  - [ ] 10.2 Wrap application with ServerConfigContext
    - Update `resources/js/app.jsx` to include context provider
    - Ensure configuration is available to all components
    - _Requirements: 2.2, 2.3_

- [ ] 11. Implement user preference storage
  - [ ] 11.1 Update server selection to store preference
    - Modify selectServer() to call UserPreferenceService
    - Store selected server as user's preference
    - Update last_server_access fields
    - _Requirements: 7.1_

  - [ ] 11.2 Update login flow to use preferred server
    - Modify AuthController login to check preferred server
    - Redirect to server selection page after login
    - Pass preferred server to frontend
    - _Requirements: 7.2_

- [ ]* 11.3 Write property test for user preference persistence
  - **Property 18: User Preference Persistence**
  - **Validates: Requirements 7.1, 7.2, 7.3**

- [ ] 12. Checkpoint - Ensure frontend integration tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 13. Implement database transaction safety
  - [ ] 13.1 Add transaction wrappers to user modifications
    - Wrap user create, update, delete in database transactions
    - Add rollback on error
    - _Requirements: 5.3_

  - [ ] 13.2 Implement database locking for concurrent modifications
    - Use lockForUpdate() on user queries before modifications
    - Implement last write wins strategy
    - _Requirements: 5.4, 8.6_

  - [ ] 13.3 Add modification audit logging
    - Log all user modifications with server_id
    - Include timestamp and operation type
    - _Requirements: 5.5_

  - [ ] 13.4 Add conflict resolution metadata
    - Update user records with last_modified_by_server
    - Update last_modified_at timestamp
    - _Requirements: 8.9_

- [ ]* 13.5 Write property test for transaction atomicity
  - **Property 13: Transaction Atomicity**
  - **Validates: Requirements 5.3**

- [ ]* 13.6 Write property test for concurrent modification safety
  - **Property 14: Concurrent Modification Safety**
  - **Validates: Requirements 5.4, 8.6**

- [ ]* 13.7 Write property test for modification audit logging
  - **Property 15: Modification Audit Logging**
  - **Validates: Requirements 5.5**

- [ ]* 13.8 Write property test for conflict metadata tracking
  - **Property 22: Conflict Metadata Tracking**
  - **Validates: Requirements 8.9**

- [ ] 14. Implement sync notification system
  - [ ] 14.1 Create SyncNotificationService
    - Create service to send notifications to peer server
    - Implement methods: notifyUserCreated(), notifyUserUpdated(), notifyUserDeactivated()
    - Include sync_source flag in all requests
    - _Requirements: 3.5, 3.7_

  - [ ] 14.2 Add sync notification endpoints
    - POST /api/sync/user-created - receives user creation notifications
    - POST /api/sync/user-updated - receives user update notifications
    - POST /api/sync/user-deactivated - receives user deactivation notifications
    - Validate sync_source to prevent loops
    - _Requirements: 3.5, 3.7_

  - [ ] 14.3 Integrate sync notifications into user operations
    - Call SyncNotificationService after user create/update/deactivate
    - Handle notification failures gracefully
    - _Requirements: 3.1, 3.2, 3.3, 3.7_

- [ ]* 14.4 Write property test for sync source flag inclusion
  - **Property 6: Sync Source Flag Inclusion**
  - **Validates: Requirements 3.5**

- [ ]* 14.5 Write property test for change notification
  - **Property 7: Change Notification**
  - **Validates: Requirements 3.7**

- [ ] 15. Implement sync retry queue system
  - [ ] 15.1 Create SyncQueueService
    - Create service to manage sync operation queue
    - Implement methods: queueOperation(), retryOperation(), processQueue()
    - Add exponential backoff logic (3 retries)
    - _Requirements: 9.1, 9.2, 9.3_

  - [ ] 15.2 Create sync_queue database table
    - Create migration for sync_queue table
    - Columns: id, operation_type, payload, target_server, retry_count, last_attempt_at, status, created_at
    - _Requirements: 9.1, 9.2_

  - [ ] 15.3 Integrate queue into sync notifications
    - Catch sync notification failures
    - Queue failed operations for retry
    - Log retry exhaustion
    - _Requirements: 9.1, 9.2, 9.3, 9.4_

  - [ ] 15.4 Create queue processing command
    - Create artisan command to process sync queue
    - Schedule command to run every minute
    - Process queued operations with exponential backoff
    - _Requirements: 9.3, 9.5_

- [ ]* 15.5 Write property test for sync operation retry queue
  - **Property 24: Sync Operation Retry Queue**
  - **Validates: Requirements 9.1, 9.2**

- [ ]* 15.6 Write property test for retry with exponential backoff
  - **Property 25: Retry with Exponential Backoff**
  - **Validates: Requirements 9.3**

- [ ]* 15.7 Write property test for retry exhaustion logging
  - **Property 26: Retry Exhaustion Logging**
  - **Validates: Requirements 9.4**

- [ ]* 15.8 Write property test for queue processing on connectivity restoration
  - **Property 27: Queue Processing on Connectivity Restoration**
  - **Validates: Requirements 9.5**

- [ ] 16. Checkpoint - Ensure sync system tests pass
  - Ensure all tests pass, ask the user if questions arise.

- [ ] 17. Implement error handling and logging
  - [ ] 17.1 Add database connection error handling
    - Catch database connection exceptions
    - Display user-friendly error messages
    - Log detailed errors for administrators
    - _Requirements: 5.6_

  - [ ] 17.2 Add network error handling
    - Catch peer server connection errors
    - Set peer server status to offline
    - Allow current server to continue operating
    - _Requirements: 6.6_

  - [ ] 17.3 Add authentication error handling
    - Handle invalid transfer tokens
    - Handle expired tokens
    - Redirect to login with appropriate messages
    - _Requirements: 4.3_

  - [ ] 17.4 Add conflict logging
    - Log all sync conflicts with details
    - Include timestamps and server origins
    - Alert administrators via log entries
    - _Requirements: 8.7, 8.8_

- [ ]* 17.5 Write property test for database connection error handling
  - **Property 16: Database Connection Error Handling**
  - **Validates: Requirements 5.6**

- [ ]* 17.6 Write property test for graceful degradation
  - **Property 17: Graceful Degradation**
  - **Validates: Requirements 6.6**

- [ ]* 17.7 Write property test for conflict logging
  - **Property 23: Conflict Logging**
  - **Validates: Requirements 8.7, 8.8**

- [ ] 18. Implement security features
  - [ ] 18.1 Add CSRF protection to server selection endpoints
    - Ensure CSRF tokens are required for POST requests
    - Validate CSRF tokens on server selection and switching
    - _Requirements: 10.4_

  - [ ] 18.2 Add authentication audit logging
    - Log all cross-server authentication attempts
    - Include timestamp, user ID, source server, outcome
    - _Requirements: 10.5_

  - [ ] 18.3 Ensure Sanctum token authentication
    - Verify all cross-server communication uses Sanctum tokens
    - Add token validation middleware
    - _Requirements: 10.1, 10.2_

- [ ]* 18.4 Write property test for token-based authentication
  - **Property 28: Token-Based Authentication**
  - **Validates: Requirements 10.1**

- [ ]* 18.5 Write property test for token validation
  - **Property 29: Token Validation**
  - **Validates: Requirements 10.2**

- [ ]* 18.6 Write property test for CSRF protection
  - **Property 30: CSRF Protection**
  - **Validates: Requirements 10.4**

- [ ]* 18.7 Write property test for authentication audit logging
  - **Property 31: Authentication Audit Logging**
  - **Validates: Requirements 10.5**

- [ ] 19. Create deployment documentation
  - [ ] 19.1 Create deployment guide
    - Document environment variable configuration
    - Document database setup steps
    - Document server deployment process
    - Include troubleshooting section
    - _Requirements: 1.1, 1.2, 1.4, 1.6_

  - [ ] 19.2 Create .env.example updates
    - Add all new environment variables with descriptions
    - Provide example values for both servers
    - _Requirements: 1.4_

- [ ] 20. Final checkpoint - Integration testing
  - [ ] 20.1 Run end-to-end server selection flow test
    - Test login → server selection → redirect → dashboard
    - _Requirements: 2.1, 2.4, 4.3, 4.4_

  - [ ] 20.2 Run end-to-end server switching flow test
    - Test dashboard → switch server → redirect → dashboard
    - _Requirements: 8.2, 8.3, 8.5_

  - [ ] 20.3 Run user sync flow test
    - Test user creation on one server visible on other
    - Test user update on one server visible on other
    - _Requirements: 3.1, 3.2, 3.7_

  - [ ] 20.4 Run health check flow test
    - Test peer server offline detection
    - Test peer server online recovery
    - _Requirements: 6.1, 6.3, 6.4, 6.6_

  - [ ] 20.5 Run retry queue flow test
    - Test sync operation queuing on failure
    - Test automatic queue processing on recovery
    - _Requirements: 9.1, 9.2, 9.3, 9.5_

- [ ] 21. Final checkpoint - Ensure all tests pass
  - Ensure all tests pass, ask the user if questions arise.

## Notes

- Tasks marked with `*` are optional and can be skipped for faster MVP
- Each task references specific requirements for traceability
- Checkpoints ensure incremental validation
- Property tests validate universal correctness properties (minimum 100 iterations each)
- Unit tests validate specific examples and edge cases
- Integration tests validate end-to-end flows across components
- The shared database architecture simplifies user synchronization (no complex replication needed)
- Environment-based configuration enables same codebase deployment to both servers

