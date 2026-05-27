<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     TESTING TIMEZONE FIX\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Test reading from MySQL
echo "📊 Reading from MySQL:\n";
$mysqlAlert = DB::connection('mysql')
    ->table('alerts')
    ->where('id', 10622379)
    ->first();

echo "  MySQL receivedtime: " . $mysqlAlert->receivedtime . "\n";
echo "  MySQL createtime: " . $mysqlAlert->createtime . "\n\n";

// Test inserting into a test table in PostgreSQL
echo "📊 Testing insert into PostgreSQL:\n";

// Create a test table
DB::connection('pgsql')->statement("DROP TABLE IF EXISTS test_timezone_alerts");
DB::connection('pgsql')->statement("
    CREATE TABLE test_timezone_alerts (
        id BIGINT PRIMARY KEY,
        receivedtime TIMESTAMP,
        createtime TIMESTAMP
    )
");

// Insert the data
DB::connection('pgsql')->table('test_timezone_alerts')->insert([
    'id' => $mysqlAlert->id,
    'receivedtime' => $mysqlAlert->receivedtime,
    'createtime' => $mysqlAlert->createtime,
]);

// Read it back
$pgsqlAlert = DB::connection('pgsql')
    ->table('test_timezone_alerts')
    ->where('id', 10622379)
    ->first();

echo "  PostgreSQL receivedtime: " . $pgsqlAlert->receivedtime . "\n";
echo "  PostgreSQL createtime: " . $pgsqlAlert->createtime . "\n\n";

// Compare
echo "📊 Comparison:\n";
echo "  MySQL:      " . $mysqlAlert->receivedtime . "\n";
echo "  PostgreSQL: " . $pgsqlAlert->receivedtime . "\n";

if ($mysqlAlert->receivedtime === $pgsqlAlert->receivedtime) {
    echo "  ✅ TIMESTAMPS MATCH! Timezone fix is working!\n";
} else {
    echo "  ⚠️  TIMESTAMPS STILL DON'T MATCH\n";
    
    $mysqlTime = strtotime($mysqlAlert->receivedtime);
    $pgsqlTime = strtotime($pgsqlAlert->receivedtime);
    $diff = ($mysqlTime - $pgsqlTime) / 3600;
    echo "  Difference: " . abs($diff) . " hours\n";
}

// Cleanup
DB::connection('pgsql')->statement("DROP TABLE test_timezone_alerts");

echo "\n═══════════════════════════════════════════════════════════════\n";
