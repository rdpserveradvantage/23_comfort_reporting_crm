<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     INVESTIGATING SPECIFIC ALERT IDs\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Alert IDs with issues
$alertIds = [10622284, 10622679, 10622379, 10622291, 10622101];

echo "Checking " . count($alertIds) . " alert IDs with timezone issues...\n\n";

foreach ($alertIds as $alertId) {
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Alert ID: $alertId\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    
    // Get from MySQL
    $mysqlAlert = DB::connection('mysql')
        ->table('alerts')
        ->where('id', $alertId)
        ->first();
    
    if (!$mysqlAlert) {
        echo "  ⚠️  Not found in MySQL\n\n";
        continue;
    }
    
    echo "  MySQL:\n";
    echo "    receivedtime: " . $mysqlAlert->receivedtime . "\n";
    echo "    createtime: " . $mysqlAlert->createtime . "\n";
    
    // Determine partition table
    $createDate = date('Y-m-d', strtotime($mysqlAlert->createtime));
    $tableName = 'alerts_' . str_replace('-', '_', $createDate);
    
    // Check if partition exists
    $tableExists = DB::connection('pgsql')->select("
        SELECT EXISTS (
            SELECT FROM pg_tables 
            WHERE schemaname = 'public' 
            AND tablename = '$tableName'
        ) as exists
    ");
    
    if (!$tableExists[0]->exists) {
        echo "  ⚠️  Partition table $tableName does not exist\n\n";
        continue;
    }
    
    // Get from PostgreSQL
    $pgsqlAlert = DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->first();
    
    if (!$pgsqlAlert) {
        echo "  ⚠️  Not found in PostgreSQL partition: $tableName\n\n";
        continue;
    }
    
    echo "  PostgreSQL ($tableName):\n";
    echo "    receivedtime: " . $pgsqlAlert->receivedtime . "\n";
    echo "    createtime: " . $pgsqlAlert->createtime . "\n";
    
    if (isset($pgsqlAlert->synced_at)) {
        echo "    synced_at: " . $pgsqlAlert->synced_at . "\n";
    }
    
    if (isset($pgsqlAlert->sync_batch_id)) {
        echo "    sync_batch_id: " . $pgsqlAlert->sync_batch_id . "\n";
    }
    
    // Calculate difference
    $mysqlTime = strtotime($mysqlAlert->receivedtime);
    $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
    $diff = ($mysqlTime - $pgsqlTime) / 3600;
    
    echo "  Difference: " . number_format($diff, 2) . " hours\n";
    
    if (abs($diff) < 0.1) {
        echo "  ✅ MATCH - No timezone issue\n";
    } else if (abs($diff - 5.5) < 0.1) {
        echo "  ⚠️  TIMEZONE ISSUE - 5.5 hour difference (IST to UTC)\n";
    } else {
        echo "  ⚠️  UNEXPECTED DIFFERENCE\n";
    }
    
    echo "\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
echo "Now checking a few random alerts to see if they're OK...\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Get some random alerts from the same date
$randomAlerts = DB::connection('mysql')
    ->table('alerts')
    ->whereRaw("DATE(createtime) = '2026-02-07'")
    ->where('id', '!=', 10622379)
    ->limit(5)
    ->get();

foreach ($randomAlerts as $mysqlAlert) {
    $alertId = $mysqlAlert->id;
    $tableName = 'alerts_2026_02_07';
    
    $pgsqlAlert = DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->first();
    
    if (!$pgsqlAlert) {
        continue;
    }
    
    $mysqlTime = strtotime($mysqlAlert->receivedtime);
    $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
    $diff = ($mysqlTime - $pgsqlTime) / 3600;
    
    $status = abs($diff) < 0.1 ? '✅ OK' : '⚠️  ISSUE';
    
    echo "Alert $alertId: MySQL={$mysqlAlert->receivedtime}, PG={$pgsqlAlert->receivedtime}, Diff=" . number_format($diff, 2) . "h $status\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
