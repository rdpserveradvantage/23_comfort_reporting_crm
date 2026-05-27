<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     FIX TIMEZONE FOR SPECIFIC ALERT IDs\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Specific alert IDs with timezone issues
$alertIds = [10622284, 10622679, 10622379, 10622291, 10622101];

echo "Fixing timezone for " . count($alertIds) . " specific alerts...\n\n";

$fixed = 0;
$notFound = 0;

foreach ($alertIds as $alertId) {
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Alert ID: $alertId\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    
    // Get from MySQL to determine the partition table
    $mysqlAlert = DB::connection('mysql')
        ->table('alerts')
        ->where('id', $alertId)
        ->first();
    
    if (!$mysqlAlert) {
        echo "  ⚠️  Not found in MySQL\n\n";
        $notFound++;
        continue;
    }
    
    // Determine partition table based on createtime
    $createDate = date('Y-m-d', strtotime($mysqlAlert->createtime));
    $tableName = 'alerts_' . str_replace('-', '_', $createDate);
    
    echo "  Partition table: $tableName\n";
    
    // Check if partition table exists
    $tableExists = DB::connection('pgsql')->select("
        SELECT EXISTS (
            SELECT FROM pg_tables 
            WHERE schemaname = 'public' 
            AND tablename = '$tableName'
        ) as exists
    ");
    
    if (!$tableExists[0]->exists) {
        echo "  ⚠️  Partition table does not exist\n\n";
        $notFound++;
        continue;
    }
    
    // Get current data from PostgreSQL
    $pgsqlAlert = DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->first();
    
    if (!$pgsqlAlert) {
        echo "  ⚠️  Not found in PostgreSQL partition\n\n";
        $notFound++;
        continue;
    }
    
    echo "  Current PostgreSQL data:\n";
    echo "    receivedtime: " . $pgsqlAlert->receivedtime . "\n";
    echo "    createtime: " . $pgsqlAlert->createtime . "\n";
    if ($pgsqlAlert->closedtime) {
        echo "    closedtime: " . $pgsqlAlert->closedtime . "\n";
    }
    
    echo "  MySQL data (correct):\n";
    echo "    receivedtime: " . $mysqlAlert->receivedtime . "\n";
    echo "    createtime: " . $mysqlAlert->createtime . "\n";
    if ($mysqlAlert->closedtime) {
        echo "    closedtime: " . $mysqlAlert->closedtime . "\n";
    }
    
    // Calculate time difference
    $mysqlTime = strtotime($mysqlAlert->receivedtime);
    $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
    $diff = ($mysqlTime - $pgsqlTime) / 3600;
    
    echo "  Time difference: " . number_format($diff, 2) . " hours\n";
    
    if (abs($diff) < 0.1) {
        echo "  ✅ Already correct - no fix needed\n\n";
        continue;
    }
    
    // Fix the timestamps by adding 5.5 hours (330 minutes)
    echo "  Applying fix (adding 5.5 hours)...\n";
    
    $updateData = [
        'receivedtime' => DB::raw("receivedtime + INTERVAL '330 minutes'"),
        'createtime' => DB::raw("createtime + INTERVAL '330 minutes'"),
    ];
    
    // Only update closedtime if it's not null
    if ($pgsqlAlert->closedtime) {
        $updateData['closedtime'] = DB::raw("closedtime + INTERVAL '330 minutes'");
    }
    
    DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->update($updateData);
    
    // Verify the fix
    $fixedAlert = DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->first();
    
    echo "  Fixed PostgreSQL data:\n";
    echo "    receivedtime: " . $fixedAlert->receivedtime . "\n";
    echo "    createtime: " . $fixedAlert->createtime . "\n";
    if ($fixedAlert->closedtime) {
        echo "    closedtime: " . $fixedAlert->closedtime . "\n";
    }
    
    // Verify it matches MySQL
    if ($fixedAlert->receivedtime === $mysqlAlert->receivedtime) {
        echo "  ✅ FIXED - Timestamps now match MySQL!\n";
        $fixed++;
    } else {
        echo "  ⚠️  WARNING - Timestamps still don't match exactly\n";
        echo "     MySQL: " . $mysqlAlert->receivedtime . "\n";
        echo "     PostgreSQL: " . $fixedAlert->receivedtime . "\n";
    }
    
    echo "\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
echo "SUMMARY\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "Total alerts processed: " . count($alertIds) . "\n";
echo "Successfully fixed: $fixed\n";
echo "Not found: $notFound\n";
echo "═══════════════════════════════════════════════════════════════\n";
