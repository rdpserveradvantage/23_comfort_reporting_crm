<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     VERIFY FIX BEFORE APPLYING\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Check the specific alert
$alertId = 10622379;

echo "📊 Alert ID: $alertId\n\n";

// MySQL data
$mysqlAlert = DB::connection('mysql')
    ->table('alerts')
    ->where('id', $alertId)
    ->first();

echo "MySQL (Source - Correct):\n";
echo "  receivedtime: " . $mysqlAlert->receivedtime . "\n";
echo "  createtime: " . $mysqlAlert->createtime . "\n\n";

// PostgreSQL current data
$tableName = 'alerts_2026_02_07';
$pgsqlAlert = DB::connection('pgsql')
    ->table($tableName)
    ->where('id', $alertId)
    ->first();

echo "PostgreSQL (Current - Wrong):\n";
echo "  receivedtime: " . $pgsqlAlert->receivedtime . "\n";
echo "  createtime: " . $pgsqlAlert->createtime . "\n\n";

// Calculate what it will be after fix
$receivedtime = new DateTime($pgsqlAlert->receivedtime);
$receivedtime->modify('+330 minutes');

$createtime = new DateTime($pgsqlAlert->createtime);
$createtime->modify('+330 minutes');

echo "PostgreSQL (After Fix - Should Match MySQL):\n";
echo "  receivedtime: " . $receivedtime->format('Y-m-d H:i:s') . "\n";
echo "  createtime: " . $createtime->format('Y-m-d H:i:s') . "\n\n";

echo "═══════════════════════════════════════════════════════════════\n";
echo "VERIFICATION:\n";
echo "═══════════════════════════════════════════════════════════════\n";

if ($receivedtime->format('Y-m-d H:i:s') === $mysqlAlert->receivedtime) {
    echo "✅ Fix will work correctly!\n";
    echo "   After applying fix, PostgreSQL will match MySQL.\n\n";
    echo "To apply the fix, run:\n";
    echo "   php fix_timezone_in_partitions.php\n";
} else {
    echo "⚠️  Fix calculation doesn't match!\n";
    echo "   Expected: " . $mysqlAlert->receivedtime . "\n";
    echo "   Will be:  " . $receivedtime->format('Y-m-d H:i:s') . "\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
