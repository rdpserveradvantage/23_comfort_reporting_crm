<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     TIMEZONE INVESTIGATION FOR ALERT ID: 10622379\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Check MySQL timezone settings
echo "📊 MySQL Configuration:\n";
echo "─────────────────────────────────────────────────────────────\n";
$mysqlTimezone = DB::connection('mysql')->select("SELECT @@global.time_zone as global_tz, @@session.time_zone as session_tz, NOW() as now_time");
echo "  Global Timezone: " . $mysqlTimezone[0]->global_tz . "\n";
echo "  Session Timezone: " . $mysqlTimezone[0]->session_tz . "\n";
echo "  Current Time: " . $mysqlTimezone[0]->now_time . "\n\n";

// Check PostgreSQL timezone settings
echo "📊 PostgreSQL Configuration:\n";
echo "─────────────────────────────────────────────────────────────\n";
$pgsqlTimezone = DB::connection('pgsql')->select("SHOW timezone");
$pgsqlNow = DB::connection('pgsql')->select("SELECT NOW() as now_time");
echo "  Timezone: " . $pgsqlTimezone[0]->TimeZone . "\n";
echo "  Current Time: " . $pgsqlNow[0]->now_time . "\n\n";

// Check Laravel timezone
echo "📊 Laravel Configuration:\n";
echo "─────────────────────────────────────────────────────────────\n";
echo "  APP_TIMEZONE: " . config('app.timezone') . "\n";
echo "  PHP date_default_timezone_get(): " . date_default_timezone_get() . "\n";
echo "  Laravel now(): " . now() . "\n\n";

// Get the specific alert from MySQL
echo "📊 Alert ID 10622379 in MySQL:\n";
echo "─────────────────────────────────────────────────────────────\n";
$mysqlAlert = DB::connection('mysql')
    ->table('alerts')
    ->where('id', 10622379)
    ->first();

if ($mysqlAlert) {
    echo "  ID: " . $mysqlAlert->id . "\n";
    echo "  receivedtime: " . $mysqlAlert->receivedtime . "\n";
    echo "  createtime: " . $mysqlAlert->createtime . "\n";
    
    // Get the date for partition lookup
    $createDate = date('Y-m-d', strtotime($mysqlAlert->createtime));
    $tableName = 'alerts_' . str_replace('-', '_', $createDate);
    
    echo "\n📊 Alert ID 10622379 in PostgreSQL (Table: $tableName):\n";
    echo "─────────────────────────────────────────────────────────────\n";
    
    // Check if partition table exists
    $tableExists = DB::connection('pgsql')->select("SELECT EXISTS (SELECT FROM pg_tables WHERE schemaname = 'public' AND tablename = '$tableName')");
    
    if ($tableExists[0]->exists) {
        $pgsqlAlert = DB::connection('pgsql')
            ->table($tableName)
            ->where('id', 10622379)
            ->first();
        
        if ($pgsqlAlert) {
            echo "  ID: " . $pgsqlAlert->id . "\n";
            echo "  receivedtime: " . $pgsqlAlert->receivedtime . "\n";
            echo "  createtime: " . $pgsqlAlert->createtime . "\n";
            echo "  synced_at: " . $pgsqlAlert->synced_at . "\n";
            
            // Calculate time difference
            $mysqlTime = strtotime($mysqlAlert->receivedtime);
            $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
            $diff = ($mysqlTime - $pgsqlTime) / 3600; // difference in hours
            
            echo "\n📊 Time Difference Analysis:\n";
            echo "─────────────────────────────────────────────────────────────\n";
            echo "  MySQL receivedtime: " . $mysqlAlert->receivedtime . "\n";
            echo "  PostgreSQL receivedtime: " . $pgsqlAlert->receivedtime . "\n";
            echo "  Difference: " . abs($diff) . " hours\n";
            echo "  Expected IST to UTC offset: 5.5 hours\n";
            
            if (abs($diff - 5.5) < 0.1) {
                echo "  ⚠️  ISSUE CONFIRMED: Timezone conversion from IST to UTC!\n";
            }
        } else {
            echo "  ⚠️  Alert not found in PostgreSQL partition table\n";
        }
    } else {
        echo "  ⚠️  Partition table does not exist\n";
    }
} else {
    echo "  ⚠️  Alert not found in MySQL\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "DIAGNOSIS:\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "The issue is likely caused by:\n";
echo "1. MySQL storing timestamps in local timezone (IST)\n";
echo "2. PostgreSQL interpreting timestamps as UTC\n";
echo "3. No explicit timezone handling in the sync script\n";
echo "\nSOLUTION:\n";
echo "Add timezone configuration to database connections or\n";
echo "explicitly handle timezone conversion during sync.\n";
echo "═══════════════════════════════════════════════════════════════\n";
