<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HealthController extends Controller
{
    /**
     * Check backend dependencies health (database and cache).
     * Returns HTTP 200 when all services are operational, or HTTP 503 if any service fails.
     */
    public function check(): JsonResponse
    {
        $databaseUp = false;
        $cacheUp = false;

        // 1. Database Connectivity Check
        try {
            DB::select('SELECT 1');
            $databaseUp = true;
        } catch (\Throwable) {
            Log::error('Database health check failed: service unavailable', [
                'actor_type' => 'system',
                'action' => 'database_health_check',
                'reason' => 'database_unavailable',
                'service' => 'database',
            ]);
        }

        // 2. Cache Read/Write/Delete Check
        try {
            $testKey = 'health_probe_' . bin2hex(random_bytes(8));
            Cache::put($testKey, 'ok', 10);
            if (Cache::get($testKey) === 'ok') {
                $cacheUp = true;
            }
            Cache::forget($testKey);
        } catch (\Throwable) {
            Log::error('Cache health check failed: service unavailable', [
                'actor_type' => 'system',
                'action' => 'cache_health_check',
                'reason' => 'cache_unavailable',
                'service' => 'cache',
            ]);
        }

        $allHealthy = $databaseUp && $cacheUp;
        $statusCode = $allHealthy ? 200 : 503;

        return response()->json([
            'status' => $allHealthy ? 'healthy' : 'unhealthy',
            'timestamp' => now()->toIso8601String(),
            'services' => [
                'database' => $databaseUp ? 'up' : 'down',
                'cache' => $cacheUp ? 'up' : 'down',
            ],
        ], $statusCode);
    }
}

