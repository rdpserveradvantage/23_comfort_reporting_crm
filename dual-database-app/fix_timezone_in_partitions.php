<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     FIX TIMEZONE IN EXISTING PARTITIONS\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

echo "⚠️  This script will update timestamps in PostgreSQL partitions\n";
echo "    by adding 5.5 hours to correct the timezone conversion issue.\n\n";

// Get all partition tables
$partitions = DB::connection('pgsql')
    ->table('partition_registry')
    ->where('table_type', 'alerts')
    ->orderBy('partition_date')
    ->get();

if ($partitions->isEmpty()) {
    echo "No partitions found.\n";
    exit;
}

echo "Found " . count($partitions) . " partitions to fix.\n\n";

$totalFixed = 0;

foreach ($partitions as $partition) {
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Processing: {$partition->table_name} ({$partition->partition_date})\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    
    $count = DB::connection('pgsql')->table($partition->table_name)->count();
    echo "  Records: " . number_format($count) . "\n";
    
    // Update timestamps by adding 5.5 hours (330 minutes)
    echo "  Fixing timestamps...\n";
    
    DB::connection('pgsql')->statement("
        UPDATE {$partition->table_name}
        SET 
            receivedtime = receivedtime + INTERVAL '330 minutes',
            createtime = createtime + INTERVAL '330 minutes',
            closedtime = CASE WHEN closedtime IS NOT NULL THEN closedtime + INTERVAL '330 minutes' ELSE NULL END
    ");
    
    echo "  ✅ Fixed {$count} records\n\n";
    $totalFixed += $count;
}

echo "═══════════════════════════════════════════════════════════════\n";
echo "✅ TIMEZONE FIX COMPLETE!\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "Total records fixed: " . number_format($totalFixed) . "\n";
echo "═══════════════════════════════════════════════════════════════\n";
