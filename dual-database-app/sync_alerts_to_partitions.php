<?php

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

echo "═══════════════════════════════════════════════════════════════\n";
echo "     SYNC MYSQL ALERTS TO POSTGRESQL PARTITIONS\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

// Configuration
$batchSize = 10000;
$dateColumn = 'createtime'; // Using createtime as the date column

// Step 1: Get date range from MySQL
echo "📊 Analyzing MySQL alerts table...\n";
$mysqlCount = DB::connection('mysql')->table('alerts')->count();
echo "  Total alerts in MySQL: " . number_format($mysqlCount) . "\n";

$dateRange = DB::connection('mysql')
    ->table('alerts')
    ->selectRaw("MIN(DATE($dateColumn)) as min_date, MAX(DATE($dateColumn)) as max_date")
    ->first();

echo "  Date range: {$dateRange->min_date} to {$dateRange->max_date}\n\n";

// Step 2: Get unique dates (only valid dates from 2020 onwards)
echo "📅 Getting unique dates (2020 onwards)...\n";
$dates = DB::connection('mysql')
    ->table('alerts')
    ->selectRaw("DISTINCT DATE($dateColumn) as alert_date")
    ->whereRaw("YEAR($dateColumn) >= 2020")
    ->whereRaw("YEAR($dateColumn) <= 2030")
    ->orderBy('alert_date')
    ->pluck('alert_date');

echo "  Found " . count($dates) . " unique dates\n\n";

// Step 3: Process each date
$totalSynced = 0;
$totalPartitions = 0;

foreach ($dates as $date) {
    $formattedDate = str_replace('-', '_', $date);
    $tableName = "alerts_{$formattedDate}";
    
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    echo "Processing: $date → $tableName\n";
    echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";
    
    // Count records for this date
    $dateCount = DB::connection('mysql')
        ->table('alerts')
        ->whereRaw("DATE($dateColumn) = ?", [$date])
        ->count();
    
    echo "  Records for this date: " . number_format($dateCount) . "\n";
    
    // Check if partition table exists
    $tableExists = Schema::connection('pgsql')->hasTable($tableName);
    
    if (!$tableExists) {
        echo "  📋 Creating partition table: $tableName\n";
        
        // Create partition table with correct MySQL alerts schema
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
            
            // Add indexes for common queries
            $table->index('createtime');
            $table->index('panelid');
            $table->index('zone');
            $table->index('alarm');
            $table->index('status');
        });
        
        echo "  ✅ Table created\n";
    } else {
        echo "  ✅ Table already exists\n";
        
        // Check if already synced
        $existingCount = DB::connection('pgsql')->table($tableName)->count();
        if ($existingCount > 0) {
            echo "  ⚠️  Table already has $existingCount records - truncating...\n";
            DB::connection('pgsql')->table($tableName)->truncate();
        }
    }
    
    // Sync data in batches
    echo "  📥 Syncing data in batches of " . number_format($batchSize) . "...\n";
    
    $offset = 0;
    $synced = 0;
    
    while (true) {
        $batch = DB::connection('mysql')
            ->table('alerts')
            ->whereRaw("DATE($dateColumn) = ?", [$date])
            ->offset($offset)
            ->limit($batchSize)
            ->get();
        
        if ($batch->isEmpty()) {
            break;
        }
        
        // Prepare batch for insert
        $insertData = [];
        foreach ($batch as $record) {
            $insertData[] = [
                'id' => $record->id,
                'panelid' => $record->panelid,
                'seqno' => $record->seqno,
                'zone' => $record->zone,
                'alarm' => $record->alarm,
                'createtime' => $record->createtime,
                'receivedtime' => $record->receivedtime,
                'comment' => $record->comment,
                'status' => $record->status,
                'sendtoclient' => $record->sendtoclient,
                'closedBy' => $record->closedBy,
                'closedtime' => $record->closedtime,
                'sendip' => $record->sendip,
                'alerttype' => $record->alerttype,
                'location' => $record->location,
                'priority' => $record->priority,
                'AlertUserStatus' => $record->AlertUserStatus,
                'level' => $record->level,
                'sip2' => $record->sip2,
                'c_status' => $record->c_status,
                'auto_alert' => $record->auto_alert,
                'critical_alerts' => $record->critical_alerts,
                'Readstatus' => $record->Readstatus,
                'synced_at' => now(),
                'sync_batch_id' => $record->sync_batch_id,
            ];
        }
        
        // Insert batch
        DB::connection('pgsql')->table($tableName)->insert($insertData);
        
        $synced += count($batch);
        $offset += $batchSize;
        
        echo "    ✓ Synced: " . number_format($synced) . " / " . number_format($dateCount) . "\r";
    }
    
    echo "\n  ✅ Completed: " . number_format($synced) . " records synced\n";
    
    // Update partition registry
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
    $totalPartitions++;
    
    echo "\n";
}

echo "═══════════════════════════════════════════════════════════════\n";
echo "✅ SYNC COMPLETE!\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "Total partitions created: $totalPartitions\n";
echo "Total records synced: " . number_format($totalSynced) . "\n";
echo "═══════════════════════════════════════════════════════════════\n";
