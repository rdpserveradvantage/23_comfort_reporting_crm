<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "           SYNC STATUS CHECK\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Check partition registry
$partitions = DB::connection('pgsql')
    ->table('partition_registry')
    ->where('table_type', 'alerts')
    ->orderBy('partition_date', 'desc')
    ->get();

if ($partitions->isEmpty()) {
    echo "No partitions found in registry.\n\n";
} else {
    echo "Partitions in registry:\n";
    $totalRecords = 0;
    foreach ($partitions as $partition) {
        $actualCount = DB::connection('pgsql')->table($partition->table_name)->count();
        $match = ($actualCount == $partition->record_count) ? '✅' : '⚠️';
        echo "  $match {$partition->table_name}: " . number_format($actualCount) . " records (registry: " . number_format($partition->record_count) . ")\n";
        $totalRecords += $actualCount;
    }
    echo "\nTotal records across all partitions: " . number_format($totalRecords) . "\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";

// Check for partition tables not in registry
$allTables = DB::connection('pgsql')->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename LIKE 'alerts_%' ORDER BY tablename");

echo "\nAll alert partition tables:\n";
foreach ($allTables as $table) {
    $count = DB::connection('pgsql')->table($table->tablename)->count();
    echo "  {$table->tablename}: " . number_format($count) . " records\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
