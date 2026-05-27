<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Check if table exists
if (!Schema::connection('pgsql')->hasTable('table_sync_errors')) {
    echo "📋 Creating table_sync_errors table...\n";
    
    Schema::connection('pgsql')->create('table_sync_errors', function (Blueprint $table) {
        $table->id();
        $table->foreignId('configuration_id')
            ->constrained('table_sync_configurations')
            ->onDelete('cascade');
        $table->string('source_table', 255);
        $table->unsignedBigInteger('record_id');
        $table->jsonb('record_data');
        $table->text('error_message');
        $table->integer('retry_count')->default(0);
        $table->timestamp('last_retry_at')->nullable();
        $table->timestamp('resolved_at')->nullable();
        $table->timestamps();

        $table->index('configuration_id');
        $table->index('source_table');
        $table->index('record_id');
        $table->index('retry_count');
        $table->index('resolved_at');
    });
    
    echo "✅ Table created successfully!\n\n";
} else {
    echo "✅ Table table_sync_errors already exists\n\n";
}

// Import data
$csvFile = __DIR__ . '/data_to_import/table_sync_errors.csv';

if (!file_exists($csvFile)) {
    echo "❌ table_sync_errors.csv not found\n";
    exit(1);
}

echo "📥 Importing table_sync_errors data...\n";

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
        
        // Check if record exists
        if (isset($data['id'])) {
            $exists = DB::connection('pgsql')
                ->table('table_sync_errors')
                ->where('id', $data['id'])
                ->exists();
            
            if ($exists) {
                $skipped++;
                continue;
            }
        }
        
        DB::connection('pgsql')->table('table_sync_errors')->insert($data);
        $imported++;
        echo "  ✅ Imported error: {$data['source_table']} - Record ID {$data['record_id']}\n";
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
$count = DB::connection('pgsql')->table('table_sync_errors')->count();
echo "Total sync errors in database: $count\n";

if ($count > 0) {
    echo "\nRecent errors:\n";
    $errors = DB::connection('pgsql')
        ->table('table_sync_errors')
        ->orderBy('created_at', 'desc')
        ->limit(5)
        ->get();
    
    foreach ($errors as $error) {
        $resolved = $error->resolved_at ? '✅ Resolved' : '❌ Unresolved';
        echo "  $resolved {$error->source_table} (Record {$error->record_id}) - Retries: {$error->retry_count}\n";
    }
}
