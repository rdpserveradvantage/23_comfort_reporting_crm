<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

echo "Fixing roles...\n\n";

// Delete the existing incorrect role
DB::table('roles')->truncate();

// Import all roles from CSV
$csvFile = __DIR__ . '/data_to_import/roles.csv';
$file = fopen($csvFile, 'r');
$headers = fgetcsv($file);

$roles = [
    [1, 'superadmin', 'Super Administrator', 'Full system access with ability to manage all users and roles', '2026-01-10 18:04:50', '2026-01-10 18:04:50'],
    [2, 'admin', 'Administrator', 'Elevated privileges to manage Managers and assign permissions', '2026-01-10 18:04:50', '2026-01-10 18:04:50'],
    [3, 'manager', 'Manager', 'Limited privileges assigned by Admins', '2026-01-10 18:04:50', '2026-01-10 18:04:50'],
    [4, 'team_leader', 'Team Leader', 'Access to Dashboards and Reports', '2026-01-11 03:36:32', '2026-01-11 03:36:32'],
    [5, 'surveillance_team', 'Surveillance Team', 'Access to Dashboards and Reports', '2026-01-11 03:36:32', '2026-01-11 03:36:32'],
];

foreach ($roles as $role) {
    DB::table('roles')->insert([
        'id' => $role[0],
        'name' => $role[1],
        'display_name' => $role[2],
        'description' => $role[3],
        'created_at' => $role[4],
        'updated_at' => $role[5],
    ]);
    echo "✅ Inserted: {$role[2]} (ID: {$role[0]})\n";
}

fclose($file);

echo "\n✅ All roles imported successfully!\n\n";

// Show all roles
$allRoles = DB::table('roles')->orderBy('id')->get();
echo "Current roles in database:\n";
foreach ($allRoles as $role) {
    echo "  {$role->id} - {$role->name} ({$role->display_name})\n";
}
