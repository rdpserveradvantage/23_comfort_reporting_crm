<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Check if table exists
if (!Schema::connection('pgsql')->hasTable('partition_registry')) {
    echo "📋 Creating partition_registry table...\n";
    
    Schema::connection('pgsql')->create('partition_registry', function (Blueprint $table) {
        $table->id();
        $table->string('table_name', 100)->unique();
        $table->date('partition_date');
        $table->bigInteger('record_count')->default(0);
        $table->timestamp('created_at')->useCurrent();
        $table->timestamp('last_synced_at')->nullable();
        $table->string('table_type', 50)->nullable(); // Added for CSV compatibility
        
        $table->index('partition_date');
        $table->index('table_name');
    });
    
    echo "✅ Table created successfully!\n\n";
} else {
    echo "✅ Table partition_registry already exists\n\n";
}

// Import data
$csvFile = __DIR__ . '/data_to_import/partition_registry.csv';

if (!file_exists($csvFile)) {
    echo "❌ partition_registry.csv not found\n";
    exit(1);
}

echo "📥 Importing partition_registry data...\n";

$file = fopen($csvFile, 'r');
$headers = fgetcsv($file);

$imported = 0;
$skipped = 0;

DB::beginTransaction();

try {
    while (($row = fgetcsv($file)) !== false) {
        if (count($row) !== count($headers)) {
            continue;
        }
        
        $data = array_combine($headers, $row);
        
        // Convert empty strings to null
        foreach ($data as $key => $value) {
            if ($value === '' || $value === 'NULL') {
                $data[$key] = null;
            }
        }
        
        // Skip if all values are null (empty row)
        if (empty(array_filter($data))) {
            continue;
        }
        
        // Check if record exists by table_name
        $exists = DB::connection('pgsql')
            ->table('partition_registry')
            ->where('table_name', $data['table_name'])
            ->exists();
        
        if ($exists) {
            // Update existing record
            DB::connection('pgsql')
                ->table('partition_registry')
                ->where('table_name', $data['table_name'])
                ->update([
                    'partition_date' => $data['partition_date'],
                    'record_count' => $data['record_count'],
                    'last_synced_at' => $data['last_synced_at'],
                    'table_type' => $data['table_type'] ?? null,
                ]);
            $skipped++;
            echo "  ✏️  Updated: {$data['table_name']} ({$data['record_count']} records)\n";
        } else {
            DB::connection('pgsql')->table('partition_registry')->insert($data);
            $imported++;
            echo "  ✅ Imported: {$data['table_name']} ({$data['record_count']} records)\n";
        }
    }
    
    DB::commit();
    echo "\n✅ Import complete! Imported: $imported, Updated: $skipped\n\n";
    
} catch (Exception $e) {
    DB::rollBack();
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

fclose($file);

// Show summary
echo "Partition registry summary:\n";
$partitions = DB::connection('pgsql')
    ->table('partition_registry')
    ->orderBy('partition_date', 'desc')
    ->get();

$totalRecords = 0;
foreach ($partitions as $partition) {
    $totalRecords += $partition->record_count;
    echo "  📅 {$partition->table_name} ({$partition->partition_date}): " . number_format($partition->record_count) . " records\n";
}

echo "\nTotal partitions: " . count($partitions) . "\n";
echo "Total records across all partitions: " . number_format($totalRecords) . "\n";
