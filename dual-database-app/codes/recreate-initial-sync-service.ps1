# ============================================
# Recreate AlertInitialSync Service with NSSM
# Run as Administrator
# ============================================

# Check if running as Administrator
$currentPrincipal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $currentPrincipal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Write-Host "ERROR: This script must be run as Administrator!" -ForegroundColor Red
    Write-Host "Right-click PowerShell and select 'Run as Administrator'" -ForegroundColor Yellow
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host "=== Recreate AlertInitialSync Service ===" -ForegroundColor Cyan
Write-Host ""

# Configuration
$PHP_PATH = "C:\wamp64\bin\php\php8.4.11\php.exe"
$PROJECT_PATH = (Get-Location).Path
$NSSM_PATH = "nssm"  # Assuming nssm is in PATH, otherwise use full path

# Verify paths
Write-Host "Checking configuration..." -ForegroundColor Yellow
Write-Host "  PHP: $PHP_PATH" -ForegroundColor Gray
Write-Host "  Project: $PROJECT_PATH" -ForegroundColor Gray
Write-Host ""

if (-not (Test-Path $PHP_PATH)) {
    Write-Host "ERROR: PHP not found at $PHP_PATH" -ForegroundColor Red
    Read-Host "Press Enter to exit"
    exit 1
}

# Step 1: Remove the broken service
Write-Host "Step 1: Removing broken service..." -ForegroundColor Yellow
try {
    & $NSSM_PATH stop AlertInitialSync 2>$null
    Start-Sleep -Seconds 2
    & $NSSM_PATH remove AlertInitialSync confirm 2>$null
    Start-Sleep -Seconds 2
    Write-Host "  OK Old service removed" -ForegroundColor Green
} catch {
    Write-Host "  (Service may not exist, continuing...)" -ForegroundColor Gray
}
Write-Host ""

# Step 2: Create new service with correct command
Write-Host "Step 2: Creating new service..." -ForegroundColor Yellow

# Install service with Laravel scheduler
& $NSSM_PATH install AlertInitialSync $PHP_PATH "artisan" "schedule:work"

if ($LASTEXITCODE -ne 0) {
    Write-Host "  ERROR: Failed to install service" -ForegroundColor Red
    Read-Host "Press Enter to exit"
    exit 1
}

Write-Host "  OK Service installed" -ForegroundColor Green
Write-Host ""

# Step 3: Configure service
Write-Host "Step 3: Configuring service..." -ForegroundColor Yellow

& $NSSM_PATH set AlertInitialSync AppDirectory $PROJECT_PATH
& $NSSM_PATH set AlertInitialSync DisplayName "Alert Initial Sync Worker"
& $NSSM_PATH set AlertInitialSync Description "Continuously syncs new alerts from MySQL to PostgreSQL partitioned tables every minute"
& $NSSM_PATH set AlertInitialSync Start SERVICE_AUTO_START
& $NSSM_PATH set AlertInitialSync AppExit Default Restart
& $NSSM_PATH set AlertInitialSync AppRestartDelay 5000

# Set log files
$LogDir = Join-Path $PROJECT_PATH "storage\logs"
if (-not (Test-Path $LogDir)) {
    New-Item -ItemType Directory -Path $LogDir -Force | Out-Null
}

& $NSSM_PATH set AlertInitialSync AppStdout (Join-Path $LogDir "initial-sync-service.log")
& $NSSM_PATH set AlertInitialSync AppStderr (Join-Path $LogDir "initial-sync-service-error.log")

# Rotate logs (10MB max)
& $NSSM_PATH set AlertInitialSync AppStdoutCreationDisposition 4
& $NSSM_PATH set AlertInitialSync AppStderrCreationDisposition 4
& $NSSM_PATH set AlertInitialSync AppRotateFiles 1
& $NSSM_PATH set AlertInitialSync AppRotateOnline 1
& $NSSM_PATH set AlertInitialSync AppRotateBytes 10485760

Write-Host "  OK Service configured" -ForegroundColor Green
Write-Host ""

# Step 4: Start service
Write-Host "Step 4: Starting service..." -ForegroundColor Yellow

& $NSSM_PATH start AlertInitialSync

Start-Sleep -Seconds 3

# Check status
$status = & $NSSM_PATH status AlertInitialSync

if ($status -eq "SERVICE_RUNNING") {
    Write-Host "  OK Service started successfully!" -ForegroundColor Green
} else {
    Write-Host "  WARNING: Service status: $status" -ForegroundColor Yellow
    Write-Host "  Check error log: storage\logs\initial-sync-service-error.log" -ForegroundColor Gray
}

Write-Host ""
Write-Host "=== Service Created ===" -ForegroundColor Cyan
Write-Host ""
Write-Host "Service Details:" -ForegroundColor Yellow
Write-Host "  Name: AlertInitialSync" -ForegroundColor White
Write-Host "  Display Name: Alert Initial Sync Worker" -ForegroundColor White
Write-Host "  Command: php artisan schedule:work" -ForegroundColor White
Write-Host "  Status: $status" -ForegroundColor $(if ($status -eq "SERVICE_RUNNING") { 'Green' } else { 'Yellow' })
Write-Host ""

Write-Host "What it does:" -ForegroundColor Yellow
Write-Host "  - Runs Laravel scheduler continuously" -ForegroundColor White
Write-Host "  - Syncs new alerts every minute" -ForegroundColor White
Write-Host "  - Processes ~100,000 records per minute" -ForegroundColor White
Write-Host "  - Auto-restarts if it crashes" -ForegroundColor White
Write-Host "  - Starts automatically on boot" -ForegroundColor White
Write-Host ""

Write-Host "View logs:" -ForegroundColor Yellow
Write-Host "  Get-Content storage\logs\initial-sync-service.log -Tail 50 -Wait" -ForegroundColor Gray
Write-Host ""

Write-Host "Manage service:" -ForegroundColor Yellow
Write-Host "  Get-Service AlertInitialSync" -ForegroundColor Gray
Write-Host "  Restart-Service AlertInitialSync" -ForegroundColor Gray
Write-Host "  Stop-Service AlertInitialSync" -ForegroundColor Gray
Write-Host ""

Write-Host "Check all services:" -ForegroundColor Yellow
Write-Host "  .\codes\check-all-nssm-services.ps1" -ForegroundColor Gray
Write-Host ""

Read-Host "Press Enter to exit"

