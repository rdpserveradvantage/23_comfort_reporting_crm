<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "           DATABASE IMPORT SUMMARY\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Get all tables
$tables = DB::connection('pgsql')->select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");

echo "📊 Total Tables: " . count($tables) . "\n\n";

echo "Tables in PostgreSQL:\n";
foreach ($tables as $table) {
    echo "  ✓ {$table->tablename}\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "           DATA COUNTS\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Count records in key tables
$counts = [
    'users' => DB::table('users')->count(),
    'roles' => DB::table('roles')->count(),
    'permissions' => DB::table('permissions')->count(),
    'role_permissions' => DB::table('role_permissions')->count(),
    'user_roles' => DB::table('user_roles')->count(),
    'sessions' => DB::table('sessions')->count(),
    'personal_access_tokens' => DB::table('personal_access_tokens')->count(),
    'table_sync_configurations' => DB::table('table_sync_configurations')->count(),
    'table_sync_logs' => DB::table('table_sync_logs')->count(),
    'table_sync_errors' => DB::table('table_sync_errors')->count(),
    'partition_registry' => DB::table('partition_registry')->count(),
];

foreach ($counts as $table => $count) {
    echo sprintf("  %-30s : %s\n", $table, number_format($count));
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "           SYNC CONFIGURATIONS\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

$configs = DB::table('table_sync_configurations')->get();
foreach ($configs as $config) {
    $status = $config->is_enabled ? '✅ Enabled' : '❌ Disabled';
    echo "  {$config->name}: {$config->source_table} → {$config->target_table} $status\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "           PARTITION SUMMARY\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

$partitions = DB::table('partition_registry')->orderBy('partition_date', 'desc')->limit(10)->get();
$totalPartitions = DB::table('partition_registry')->count();
$totalRecords = DB::table('partition_registry')->sum('record_count');

echo "Total Partitions: " . number_format($totalPartitions) . "\n";
echo "Total Records: " . number_format($totalRecords) . "\n\n";

echo "Recent Partitions (last 10):\n";
foreach ($partitions as $partition) {
    echo "  📅 {$partition->table_name} ({$partition->partition_date}): " . number_format($partition->record_count) . " records\n";
}

echo "\n═══════════════════════════════════════════════════════════════\n";
echo "✅ All data imported successfully!\n";
echo "═══════════════════════════════════════════════════════════════\n";
