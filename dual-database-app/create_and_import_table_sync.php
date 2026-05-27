<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Check if table exists
if (!Schema::connection('pgsql')->hasTable('table_sync_configurations')) {
    echo "📋 Creating table_sync_configurations table...\n";
    
    Schema::connection('pgsql')->create('table_sync_configurations', function (Blueprint $table) {
        $table->id();
        $table->string('name', 255);
        $table->string('source_table', 255);
        $table->string('target_table', 255);
        $table->string('primary_key_column', 255)->default('id');
        $table->string('sync_marker_column', 255)->default('synced_at');
        $table->jsonb('column_mappings')->default('{}');
        $table->jsonb('excluded_columns')->default('[]');
        $table->integer('batch_size')->default(10000);
        $table->string('schedule', 100)->nullable();
        $table->boolean('is_enabled')->default(true);
        $table->timestamp('last_sync_at')->nullable();
        $table->string('last_sync_status', 50)->nullable();
        $table->timestamps();

        $table->unique('source_table');
        $table->index('is_enabled');
        $table->index('last_sync_at');
    });
    
    echo "✅ Table created successfully!\n\n";
} else {
    echo "✅ Table table_sync_configurations already exists\n\n";
}

// Import data
$csvFile = __DIR__ . '/data_to_import/table_sync_configurations.csv';

if (!file_exists($csvFile)) {
    echo "❌ table_sync_configurations.csv not found\n";
    exit(1);
}

echo "📥 Importing table_sync_configurations data...\n";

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
        
        // Convert boolean 't' to true, 'f' to false
        if (isset($data['is_enabled'])) {
            $data['is_enabled'] = ($data['is_enabled'] === 't' || $data['is_enabled'] === 'true' || $data['is_enabled'] === '1');
        }
        
        // Check if record exists
        $exists = DB::connection('pgsql')
            ->table('table_sync_configurations')
            ->where('source_table', $data['source_table'])
            ->exists();
        
        if ($exists) {
            $skipped++;
            echo "  ⏭️  Skipped: {$data['name']} (already exists)\n";
            continue;
        }
        
        DB::connection('pgsql')->table('table_sync_configurations')->insert($data);
        $imported++;
        echo "  ✅ Imported: {$data['name']}\n";
    }
    
    DB::commit();
    echo "\n✅ Import complete! Imported: $imported, Skipped: $skipped\n\n";
    
} catch (Exception $e) {
    DB::rollBack();
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

fclose($file);

// Show all configurations
echo "All table sync configurations:\n";
$configs = DB::connection('pgsql')->table('table_sync_configurations')->get();
foreach ($configs as $config) {
    $status = $config->is_enabled ? '✅ Enabled' : '❌ Disabled';
    echo "  {$config->id} - {$config->name} ({$config->source_table} → {$config->target_table}) $status\n";
}
