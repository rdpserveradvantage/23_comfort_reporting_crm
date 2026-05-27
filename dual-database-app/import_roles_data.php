<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$csvFile = __DIR__ . '/data_to_import/roles.csv';

if (!file_exists($csvFile)) {
    echo "❌ roles.csv not found\n";
    exit(1);
}

echo "📥 Importing roles...\n";

$file = fopen($csvFile, 'r');
$headers = fgetcsv($file);

$imported = 0;
$updated = 0;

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
        
        // Check if role exists by name
        $exists = DB::table('roles')->where('name', $data['name'])->first();
        
        if ($exists) {
            // Update existing role
            DB::table('roles')
                ->where('name', $data['name'])
                ->update([
                    'display_name' => $data['display_name'],
                    'description' => $data['description'],
                    'updated_at' => $data['updated_at'],
                ]);
            $updated++;
            echo "  ✏️  Updated role: {$data['name']}\n";
        } else {
            // Insert new role
            DB::table('roles')->insert($data);
            $imported++;
            echo "  ✅ Inserted role: {$data['name']}\n";
        }
    }
    
    DB::commit();
    echo "\n✅ Import complete! Imported: $imported, Updated: $updated\n\n";
    
} catch (Exception $e) {
    DB::rollBack();
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

fclose($file);

// Show all roles
echo "All roles in database:\n";
$roles = DB::table('roles')->orderBy('id')->get();
foreach ($roles as $role) {
    echo "  {$role->id} - {$role->name} ({$role->display_name})\n";
}
