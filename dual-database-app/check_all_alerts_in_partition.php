<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     CHECKING ALL ALERTS IN PARTITION\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

$tableName = 'alerts_2026_02_07';

// Get total count
$totalCount = DB::connection('pgsql')->table($tableName)->count();
echo "Total alerts in $tableName: " . number_format($totalCount) . "\n\n";

// Sample 20 alerts and compare with MySQL
echo "Sampling 20 alerts to check for timezone issues...\n\n";

$sampleAlerts = DB::connection('pgsql')
    ->table($tableName)
    ->orderBy('id')
    ->limit(20)
    ->get();

$issueCount = 0;
$okCount = 0;

foreach ($sampleAlerts as $pgsqlAlert) {
    $alertId = $pgsqlAlert->id;
    
    // Get from MySQL
    $mysqlAlert = DB::connection('mysql')
        ->table('alerts')
        ->where('id', $alertId)
        ->first();
    
    if (!$mysqlAlert) {
        echo "Alert $alertId: Not found in MySQL\n";
        continue;
    }
    
    $mysqlTime = strtotime($mysqlAlert->receivedtime);
    $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
    $diff = ($mysqlTime - $pgsqlTime) / 3600;
    
    if (abs($diff) < 0.1) {
        $okCount++;
        echo "Alert $alertId: ✅ OK (diff: " . number_format($diff, 2) . "h)\n";
    } else {
        $issueCount++;
        echo "Alert $alertId: ⚠️  ISSUE (diff: " . number_format($diff, 2) . "h) - MySQL: {$mysqlAlert->receivedtime}, PG: {$pgsqlAlert->receivedtime}\n";
    }
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "SUMMARY:\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "Checked: 20 alerts\n";
echo "OK: $okCount\n";
echo "Issues: $issueCount\n";

if ($issueCount > 0 && $okCount > 0) {
    echo "\n⚠️  MIXED RESULTS: Some alerts have timezone issues, others don't!\n";
    echo "This suggests the partition was synced in multiple batches,\n";
    echo "possibly before and after a configuration change.\n";
} else if ($issueCount > 0) {
    echo "\n⚠️  ALL sampled alerts have timezone issues.\n";
    echo "The entire partition likely needs to be fixed.\n";
} else {
    echo "\n✅ All sampled alerts are OK!\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "Checking sync_batch_id distribution...\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

$batchDistribution = DB::connection('pgsql')
    ->table($tableName)
    ->selectRaw('sync_batch_id, COUNT(*) as count, MIN(synced_at) as first_sync, MAX(synced_at) as last_sync')
    ->groupBy('sync_batch_id')
    ->orderBy('sync_batch_id')
    ->get();

foreach ($batchDistribution as $batch) {
    echo "Batch {$batch->sync_batch_id}: " . number_format($batch->count) . " alerts (synced: {$batch->first_sync} to {$batch->last_sync})\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
