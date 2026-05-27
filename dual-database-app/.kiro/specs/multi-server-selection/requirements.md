# Requirements Document

## Introduction

This feature enables users to select between two application servers (192.168.100.21 and 192.168.100.23) after login, with automatic user synchronization between both servers. Both servers run the **same codebase** with environment-based configuration, share the same PostgreSQL database, and are on the same intranet network.

## Glossary

- **Server_21**: Application instance running at http://192.168.100.21:9000/
- **Server_23**: Application instance running at http://192.168.100.23:9000/ (current deployment)
- **User_Sync**: Automatic synchronization of user data between Server_21 and Server_23
- **Server_Selection_Page**: Post-login page where users choose their target server
- **Session**: User's authenticated session containing server preference
- **Environment_Config**: Configuration file (.env) that determines server identity and peer server URL
- **Peer_Server**: The other server in the cluster (if on Server_21, peer is Server_23 and vice versa)

## Requirements

### Requirement 1: Environment-Based Configuration

**User Story:** As a system administrator, I want to deploy the same codebase to both servers with only environment configuration changes, so that I can easily maintain and update both instances.

#### Acceptance Criteria

1. THE System SHALL use environment variables to determine the current server identity (SERVER_ID: "21" or "23")
2. THE System SHALL use environment variables to configure the peer server URL (PEER_SERVER_URL)
3. THE System SHALL read server configuration from .env file without requiring code changes
4. THE .env file SHALL include: SERVER_ID, SERVER_NAME, SERVER_URL, PEER_SERVER_URL, PEER_SERVER_NAME
5. THE System SHALL validate required environment variables on startup and display clear error messages if missing
6. THE System SHALL support easy deployment by copying the same codebase and updating only the .env file

### Requirement 2: Server Selection Interface

**User Story:** As a user, I want to select which server (21 or 23) to work with after logging in, so that I can access the appropriate application instance.

#### Acceptance Criteria

1. WHEN a user successfully logs in, THE System SHALL display a server selection page before redirecting to the dashboard
2. THE Server_Selection_Page SHALL dynamically display available servers based on environment configuration
3. THE Server_Selection_Page SHALL show current server name and peer server name from environment variables
4. WHEN a user clicks on a server option, THE System SHALL redirect to the selected server URL with authenticated session
5. THE Server_Selection_Page SHALL display server status indicators (online/offline) for each server
6. THE Server_Selection_Page SHALL be visually clear with distinct buttons for each server option
7. THE System SHALL automatically detect if running on Server_21 or Server_23 based on SERVER_ID environment variable

### Requirement 3: User Synchronization

**User Story:** As a system administrator, I want user data to automatically sync between both servers, so that users created on one server are immediately available on the other.

#### Acceptance Criteria

1. WHEN a user is created on any server, THE System SHALL automatically replicate the user record to the Peer_Server within 5 seconds
2. WHEN a user is updated on any server, THE System SHALL automatically sync the changes to the Peer_Server within 5 seconds
3. WHEN a user is deactivated on any server, THE System SHALL automatically deactivate the user on the Peer_Server
4. THE System SHALL use the PEER_SERVER_URL from environment configuration for sync API calls
5. THE System SHALL prevent infinite sync loops by including a sync_source flag in sync requests
6. THE System SHALL use the same PostgreSQL database for both servers (shared database approach)
7. WHEN using shared database, THE System SHALL use database triggers or application-level webhooks to notify the Peer_Server of changes

### Requirement 4: Session Management

**User Story:** As a user, I want my authentication to work seamlessly across both servers, so that I don't need to log in again after selecting a server.

#### Acceptance Criteria

1. WHEN a user logs in, THE System SHALL create a valid authentication token
2. THE Authentication_Token SHALL be valid for both servers (shared database ensures token consistency)
3. WHEN a user selects a server, THE System SHALL transfer the authentication token to the selected server via secure URL parameter or cookie
4. THE System SHALL maintain user session state when redirecting between servers
5. WHEN a user logs out from any server, THE System SHALL invalidate the session in the shared database
6. THE System SHALL use the same session configuration (SESSION_DOMAIN) for both servers to enable cookie sharing

### Requirement 5: Database Synchronization

**User Story:** As a system administrator, I want both servers to share the same user database, so that user data remains consistent across both instances.

#### Acceptance Criteria

1. THE System SHALL use the same PostgreSQL database connection string on both servers
2. THE Database connection configuration SHALL be identical in both .env files (same DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD)
3. WHEN a user record is modified, THE System SHALL ensure ACID compliance through PostgreSQL transactions
4. THE System SHALL handle concurrent user modifications from both servers without data corruption using database locks
5. THE System SHALL log all user modifications with server_id to track which server made the change
6. WHEN database connection fails, THE System SHALL display an appropriate error message

### Requirement 6: Server Health Monitoring

**User Story:** As a user, I want to see which servers are available before selecting, so that I don't choose an offline server.

#### Acceptance Criteria

1. THE Server_Selection_Page SHALL check the health status of the current server and Peer_Server
2. THE System SHALL use PEER_SERVER_URL from environment configuration for health checks
3. WHEN the Peer_Server is offline, THE System SHALL display a "Server Unavailable" indicator
4. WHEN the Peer_Server is offline, THE System SHALL disable the selection button for that server
5. THE System SHALL perform health checks every 10 seconds while on the Server_Selection_Page
6. WHEN the Peer_Server is offline, THE System SHALL still allow access to the current server
7. THE health check endpoint SHALL be lightweight and respond within 2 seconds

### Requirement 7: User Preference Storage

**User Story:** As a user, I want the system to remember my last selected server, so that I can quickly access my preferred server on subsequent logins.

#### Acceptance Criteria

1. WHEN a user selects a server, THE System SHALL store the preference in the user's profile in the shared database
2. WHEN a user logs in again, THE System SHALL display the last selected server as the default option
3. THE System SHALL allow users to change their server preference at any time
4. THE User_Profile SHALL include a "preferred_server" field with options: "21", "23", or NULL
5. THE preferred_server field SHALL be synchronized automatically via the shared database

### Requirement 8: Cross-Server Navigation

**User Story:** As a user, I want to switch between servers without logging out, so that I can access data on both servers seamlessly.

#### Acceptance Criteria

1. THE Dashboard SHALL include a "Switch Server" option in the user menu
2. WHEN a user clicks "Switch Server", THE System SHALL display the server selection page
3. THE System SHALL maintain the user's authentication when switching servers
4. THE System SHALL use the current server's SERVER_ID to determine available switch options
5. THE System SHALL redirect to PEER_SERVER_URL when switching servers

### Requirement 8: Sync Conflict Resolution

**User Story:** As a system administrator, I want the system to handle sync conflicts intelligently, so that data integrity is maintained when both servers modify the same user simultaneously.

#### Acceptance Criteria

1. WHEN both servers modify the same user record simultaneously, THE System SHALL use "last write wins" strategy
2. THE System SHALL log all sync conflicts with timestamps and server origins
3. WHEN a sync conflict occurs, THE System SHALL notify administrators via system logs
4. THE System SHALL include conflict resolution metadata in the user record (last_modified_by_server, last_modified_at)

### Requirement 9: Network Connectivity Handling

**User Story:** As a user, I want the system to handle network issues gracefully, so that I receive clear feedback when servers are unreachable.

#### Acceptance Criteria

1. WHEN Server_21 cannot reach Server_23, THE System SHALL queue sync operations for retry
2. WHEN Server_23 cannot reach Server_21, THE System SHALL queue sync operations for retry
3. THE System SHALL retry failed sync operations up to 3 times with exponential backoff
4. WHEN sync operations fail after 3 retries, THE System SHALL log the failure and alert administrators
5. WHEN network connectivity is restored, THE System SHALL automatically process queued sync operations

### Requirement 10: Security and Authentication

**User Story:** As a security administrator, I want cross-server authentication to be secure, so that unauthorized access is prevented.

#### Acceptance Criteria

1. THE System SHALL use secure token-based authentication (Sanctum) for cross-server communication
2. THE System SHALL validate authentication tokens on both servers before allowing access
3. THE System SHALL use HTTPS for all cross-server communication (if available)
4. THE System SHALL include CSRF protection for server selection and switching operations
5. THE System SHALL log all cross-server authentication attempts for security auditing
