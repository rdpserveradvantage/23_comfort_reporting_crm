<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

/**
 * DashboardController - Dashboard statistics and metrics
 * 
 * Provides dashboard data including sites stats and alerts metrics
 */
class DashboardController extends Controller
{
    /**
     * GET /api/dashboard/stats
     * 
     * Get dashboard statistics
     */
    public function stats(Request $request): JsonResponse
    {
        try {
            // Cache dashboard stats for 5 minutes
            $stats = Cache::remember('dashboard_stats', 300, function() {
                $today = Carbon::today();
                $todayStart = $today->format('Y-m-d 00:00:00');
                $todayEnd = $today->format('Y-m-d 23:59:59');
                
                // Get today's partition table name
                $partitionTable = 'alerts_' . $today->format('Y_m_d');
                
                // Check if partition exists
                $partitionExists = DB::connection('pgsql')
                    ->table('partition_registry')
                    ->where('table_name', $partitionTable)
                    ->exists();
                
                // Sites Statistics
                $totalSites = DB::connection('pgsql')->table('sites')->count();
                $liveSites = DB::connection('pgsql')->table('sites')->where('live', 'Y')->count();
                $totalDVRSites = DB::connection('pgsql')->table('dvrsite')->count();
                $liveDVRSites = DB::connection('pgsql')->table('dvrsite')->where('live', 'Y')->count();
                
                // Today's Alerts Statistics (from partition table if exists)
                $todayAlerts = 0;
                $todayOpenAlerts = 0;
                $todayClosedAlerts = 0;
                $todayReactiveAlerts = 0;
                
                if ($partitionExists) {
                    $todayAlerts = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->count();
                    
                    $todayOpenAlerts = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->where('status', 'O')
                        ->count();
                    
                    $todayClosedAlerts = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->where('status', 'C')
                        ->count();
                    
                    // Reactive alerts (not ending with 'R')
                    $todayReactiveAlerts = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->where('alarm', 'not like', '%R')
                        ->count();
                }
                
                // Top Alert Types Today
                $topAlertTypes = [];
                if ($partitionExists) {
                    $topAlertTypes = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->select('alerttype', DB::raw('COUNT(*) as count'))
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->whereNotNull('alerttype')
                        ->groupBy('alerttype')
                        ->orderByDesc('count')
                        ->limit(5)
                        ->get()
                        ->toArray();
                }
                
                // Alerts by Status Today
                $alertsByStatus = [];
                if ($partitionExists) {
                    $alertsByStatus = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->select('status', DB::raw('COUNT(*) as count'))
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->whereNotNull('status')
                        ->groupBy('status')
                        ->get()
                        ->toArray();
                }
                
                // Hourly Alerts Distribution (Last 24 hours)
                $hourlyAlerts = [];
                if ($partitionExists) {
                    $hourlyAlerts = DB::connection('pgsql')
                        ->table($partitionTable)
                        ->select(
                            DB::raw("EXTRACT(HOUR FROM receivedtime) as hour"),
                            DB::raw('COUNT(*) as count')
                        )
                        ->whereBetween('receivedtime', [$todayStart, $todayEnd])
                        ->groupBy('hour')
                        ->orderBy('hour')
                        ->get()
                        ->toArray();
                }
                
                // Sites by Customer (Top 5)
                $sitesByCustomer = DB::connection('pgsql')
                    ->table('sites')
                    ->select('Customer', DB::raw('COUNT(*) as count'))
                    ->whereNotNull('Customer')
                    ->where('Customer', '!=', '')
                    ->groupBy('Customer')
                    ->orderByDesc('count')
                    ->limit(5)
                    ->get()
                    ->toArray();
                
                // Sites by Bank (Top 5)
                $sitesByBank = DB::connection('pgsql')
                    ->table('sites')
                    ->select('Bank', DB::raw('COUNT(*) as count'))
                    ->whereNotNull('Bank')
                    ->where('Bank', '!=', '')
                    ->groupBy('Bank')
                    ->orderByDesc('count')
                    ->limit(5)
                    ->get()
                    ->toArray();
                
                return [
                    'sites' => [
                        'total' => $totalSites,
                        'live' => $liveSites,
                        'offline' => $totalSites - $liveSites,
                        'live_percentage' => $totalSites > 0 ? round(($liveSites / $totalSites) * 100, 1) : 0,
                    ],
                    'dvr_sites' => [
                        'total' => $totalDVRSites,
                        'live' => $liveDVRSites,
                        'offline' => $totalDVRSites - $liveDVRSites,
                        'live_percentage' => $totalDVRSites > 0 ? round(($liveDVRSites / $totalDVRSites) * 100, 1) : 0,
                    ],
                    'today_alerts' => [
                        'total' => $todayAlerts,
                        'open' => $todayOpenAlerts,
                        'closed' => $todayClosedAlerts,
                        'reactive' => $todayReactiveAlerts,
                        'non_reactive' => $todayAlerts - $todayReactiveAlerts,
                    ],
                    'top_alert_types' => $topAlertTypes,
                    'alerts_by_status' => $alertsByStatus,
                    'hourly_alerts' => $hourlyAlerts,
                    'sites_by_customer' => $sitesByCustomer,
                    'sites_by_bank' => $sitesByBank,
                    'partition_exists' => $partitionExists,
                    'partition_table' => $partitionTable,
                    'date' => $today->format('Y-m-d'),
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $stats,
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch dashboard stats', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'FETCH_ERROR',
                    'message' => 'Failed to fetch dashboard statistics',
                    'details' => $e->getMessage(),
                ],
            ], 500);
        }
    }
}
