<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     VERIFY AND FIX SINGLE ALERT (ID: 10622379)\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

$alertId = 10622379;
$tableName = 'alerts_2026_02_07';

// Get current PostgreSQL data
$pgsqlAlert = DB::connection('pgsql')
    ->table($tableName)
    ->where('id', $alertId)
    ->first();

echo "Current PostgreSQL data (WRONG):\n";
echo "  receivedtime: " . $pgsqlAlert->receivedtime . "\n";
echo "  createtime: " . $pgsqlAlert->createtime . "\n\n";

echo "Expected MySQL data (CORRECT):\n";
echo "  receivedtime: 2026-02-07 15:05:01\n";
echo "  createtime: 2026-02-07 15:05:01\n\n";

// Calculate what it will be after fix
$receivedtime = new DateTime($pgsqlAlert->receivedtime);
$receivedtime->modify('+330 minutes'); // Add 5.5 hours

$createtime = new DateTime($pgsqlAlert->createtime);
$createtime->modify('+330 minutes');

echo "After fix (adding 5.5 hours):\n";
echo "  receivedtime: " . $receivedtime->format('Y-m-d H:i:s') . "\n";
echo "  createtime: " . $createtime->format('Y-m-d H:i:s') . "\n\n";

echo "═══════════════════════════════════════════════════════════════\n";
echo "Do you want to apply the fix to this single alert? (yes/no): ";
$response = trim(fgets(STDIN));

if (strtolower($response) === 'yes') {
    echo "\nApplying fix...\n";
    
    DB::connection('pgsql')->table($tableName)
        ->where('id', $alertId)
        ->update([
            'receivedtime' => $receivedtime->format('Y-m-d H:i:s'),
            'createtime' => $createtime->format('Y-m-d H:i:s'),
        ]);
    
    // Verify
    $fixed = DB::connection('pgsql')
        ->table($tableName)
        ->where('id', $alertId)
        ->first();
    
    echo "\nFixed data:\n";
    echo "  receivedtime: " . $fixed->receivedtime . "\n";
    echo "  createtime: " . $fixed->createtime . "\n";
    echo "\n✅ Fix applied successfully!\n";
} else {
    echo "\nFix not applied.\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
