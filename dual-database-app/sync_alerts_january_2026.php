<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

echo "═══════════════════════════════════════════════════════════════\n";
echo "  SYNC MYSQL ALERTS TO POSTGRESQL (JANUARY 2026)\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Configuration
$batchSize = 1000; // Reduced to avoid PostgreSQL parameter limit (65535)
$startDate = '2026-01-01';
$endDate = '2026-02-01';

// Get count for January 2026
$count = DB::connection('mysql')
    ->table('alerts')
    ->whereBetween('receivedtime', [$startDate, $endDate])
    ->count();

echo "📊 Alerts in January 2026: " . number_format($count) . "\n\n";

// Get unique dates in January 2026
$dates = DB::connection('mysql')
    ->table('alerts')
    ->selectRaw("DISTINCT DATE(receivedtime) as alert_date")
    ->whereBetween('receivedtime', [$startDate, $endDate])
    ->orderBy('alert_date')
    ->pluck('alert_date');

echo "📅 Found " . count($dates) . " days with alerts\n\n";

$totalSynced = 0;

foreach ($dates as $date) {
    $formattedDate = str_replace('-', '_', $date);
    $tableName = "alerts_{$formattedDate}";
    
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Processing: $date → $tableName\n";
    
    // Count for this date
    $dateCount = DB::connection('mysql')
        ->table('alerts')
        ->whereRaw("DATE(receivedtime) = ?", [$date])
        ->count();
    
    echo "Records: " . number_format($dateCount) . "\n";
    
    // Create table if not exists
    if (!Schema::connection('pgsql')->hasTable($tableName)) {
        echo "Creating table...\n";
        
        Schema::connection('pgsql')->create($tableName, function (Blueprint $table) {
            $table->bigInteger('id')->primary();
            $table->string('panelid', 10);
            $table->string('seqno', 100);
            $table->string('zone', 3);
            $table->string('alarm', 3);
            $table->dateTime('createtime');
            $table->dateTime('receivedtime')->nullable();
            $table->string('comment', 500)->nullable();
            $table->char('status', 1)->default('O');
            $table->char('sendtoclient', 1)->nullable();
            $table->string('closedBy', 20)->nullable();
            $table->dateTime('closedtime')->nullable();
            $table->string('sendip', 15)->nullable();
            $table->string('alerttype', 50)->nullable();
            $table->char('location', 1)->nullable();
            $table->char('priority', 1)->nullable();
            $table->string('AlertUserStatus', 50)->nullable();
            $table->integer('level')->default(0);
            $table->string('sip2', 15)->nullable();
            $table->char('c_status', 1)->default('C');
            $table->integer('auto_alert')->default(0);
            $table->string('critical_alerts', 5)->default('n');
            $table->integer('Readstatus')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->unsignedBigInteger('sync_batch_id')->nullable();
            
            $table->index('createtime');
            $table->index('receivedtime');
            $table->index('panelid');
        });
    } else {
        // Truncate existing data
        DB::connection('pgsql')->table($tableName)->truncate();
    }
    
    // Sync in batches
    $offset = 0;
    $synced = 0;
    
    while ($synced < $dateCount) {
        $batch = DB::connection('mysql')
            ->table('alerts')
            ->whereRaw("DATE(receivedtime) = ?", [$date])
            ->offset($offset)
            ->limit($batchSize)
            ->get();
        
        if ($batch->isEmpty()) {
            break;
        }
        
        $insertData = $batch->map(function($record) {
            return (array) $record;
        })->toArray();
        
        // Update synced_at
        foreach ($insertData as &$row) {
            $row['synced_at'] = now();
        }
        
        DB::connection('pgsql')->table($tableName)->insert($insertData);
        
        $synced += count($batch);
        $offset += $batchSize;
        
        echo "  Synced: " . number_format($synced) . " / " . number_format($dateCount) . "\r";
    }
    
    echo "\n✅ Completed: " . number_format($synced) . " records\n";
    
    // Update registry
    DB::connection('pgsql')->table('partition_registry')->updateOrInsert(
        ['table_name' => $tableName],
        [
            'partition_date' => $date,
            'record_count' => $synced,
            'last_synced_at' => now(),
            'table_type' => 'alerts',
            'created_at' => now(),
        ]
    );
    
    $totalSynced += $synced;
    echo "\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
echo "✅ SYNC COMPLETE!\n";
echo "Total records synced: " . number_format($totalSynced) . "\n";
echo "═══════════════════════════════════════════════════════════════\n";
