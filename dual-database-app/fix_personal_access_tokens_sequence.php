<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "Fixing personal_access_tokens sequence...\n\n";

try {
    // Get the current max ID
    $maxId = DB::table('personal_access_tokens')->max('id');
    echo "Current max ID: " . ($maxId ?? 0) . "\n";
    
    // Reset the sequence to the correct value
    $nextId = ($maxId ?? 0) + 1;
    DB::statement("SELECT setval('personal_access_tokens_id_seq', $nextId, false)");
    
    echo "Sequence reset to: $nextId\n";
    echo "✓ Fixed successfully!\n\n";
    echo "You can now login without errors.\n";
    
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
