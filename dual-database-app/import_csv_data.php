<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$dataFolder = __DIR__ . '/data_to_import';

// Import order matters due to foreign key constraints
$importOrder = [
    'roles',
    'permissions',
    'role_permissions',
    'user_roles',
    'personal_access_tokens',
    'sessions',
];

foreach ($importOrder as $table) {
    $csvFile = $dataFolder . '/' . $table . '.csv';
    
    if (!file_exists($csvFile)) {
        echo "⚠️  Skipping $table - CSV file not found\n";
        continue;
    }
    
    echo "📥 Importing $table...\n";
    
    $file = fopen($csvFile, 'r');
    $headers = fgetcsv($file);
    
    if (!$headers) {
        echo "❌ Error: Could not read headers from $table.csv\n";
        fclose($file);
        continue;
    }
    
    $imported = 0;
    $skipped = 0;
    
    DB::beginTransaction();
    
    try {
        while (($row = fgetcsv($file)) !== false) {
            if (count($row) !== count($headers)) {
                $skipped++;
                continue;
            }
            
            $data = array_combine($headers, $row);
            
            // Convert empty strings to null
            foreach ($data as $key => $value) {
                if ($value === '' || $value === 'NULL') {
                    $data[$key] = null;
                }
            }
            
            // Check if record already exists (for tables with id)
            if (isset($data['id'])) {
                $exists = DB::table($table)->where('id', $data['id'])->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }
            }
            
            DB::table($table)->insert($data);
            $imported++;
        }
        
        DB::commit();
        echo "✅ Imported $imported records into $table (skipped $skipped duplicates)\n\n";
        
    } catch (Exception $e) {
        DB::rollBack();
        echo "❌ Error importing $table: " . $e->getMessage() . "\n\n";
    }
    
    fclose($file);
}

echo "🎉 Import complete!\n\n";

// Show final counts
echo "Final counts:\n";
echo "Roles: " . DB::table('roles')->count() . "\n";
echo "Permissions: " . DB::table('permissions')->count() . "\n";
echo "Role Permissions: " . DB::table('role_permissions')->count() . "\n";
echo "User Roles: " . DB::table('user_roles')->count() . "\n";
echo "Personal Access Tokens: " . DB::table('personal_access_tokens')->count() . "\n";
echo "Sessions: " . DB::table('sessions')->count() . "\n";
