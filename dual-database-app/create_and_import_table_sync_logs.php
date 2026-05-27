<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Check if table exists
if (!Schema::connection('pgsql')->hasTable('table_sync_logs')) {
    echo "📋 Creating table_sync_logs table...\n";
    
    Schema::connection('pgsql')->create('table_sync_logs', function (Blueprint $table) {
        $table->id();
        $table->foreignId('configuration_id')
            ->constrained('table_sync_configurations')
            ->onDelete('cascade');
        $table->string('source_table', 255);
        $table->integer('records_synced')->default(0);
        $table->integer('records_failed')->default(0);
        $table->unsignedBigInteger('start_id')->nullable();
        $table->unsignedBigInteger('end_id')->nullable();
        $table->string('status', 50);
        $table->text('error_message')->nullable();
        $table->integer('duration_ms')->nullable();
        $table->timestamp('started_at');
        $table->timestamp('completed_at')->nullable();
        $table->timestamps();

        $table->index('configuration_id');
        $table->index('source_table');
        $table->index('status');
        $table->index('started_at');
        $table->index('completed_at');
    });
    
    echo "✅ Table created successfully!\n\n";
} else {
    echo "✅ Table table_sync_logs already exists\n\n";
}

// Import data
$csvFile = __DIR__ . '/data_to_import/table_sync_logs.csv';

if (!file_exists($csvFile)) {
    echo "❌ table_sync_logs.csv not found\n";
    exit(1);
}

echo "📥 Importing table_sync_logs data...\n";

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
        
        // Check if record exists
        if (isset($data['id'])) {
            $exists = DB::connection('pgsql')
                ->table('table_sync_logs')
                ->where('id', $data['id'])
                ->exists();
            
            if ($exists) {
                $skipped++;
                echo "  ⏭️  Skipped log ID: {$data['id']}\n";
                continue;
            }
        }
        
        DB::connection('pgsql')->table('table_sync_logs')->insert($data);
        $imported++;
        echo "  ✅ Imported log: {$data['source_table']} - {$data['records_synced']} records\n";
    }
    
    DB::commit();
    echo "\n✅ Import complete! Imported: $imported, Skipped: $skipped\n\n";
    
} catch (Exception $e) {
    DB::rollBack();
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

fclose($file);

// Show summary
echo "Table sync logs summary:\n";
$logs = DB::connection('pgsql')
    ->table('table_sync_logs')
    ->orderBy('started_at', 'desc')
    ->get();

foreach ($logs as $log) {
    $status = $log->status === 'completed' ? '✅' : '❌';
    echo "  $status {$log->source_table}: {$log->records_synced} synced, {$log->records_failed} failed ({$log->duration_ms}ms)\n";
}

echo "\nTotal logs: " . count($logs) . "\n";
