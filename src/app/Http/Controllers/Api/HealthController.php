<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Sonda de salud de la API (GET /api/health).
 * Comprueba la conexión a PostgreSQL y Redis usando los NOMBRES DE SERVICIO de la red interna
 * de Docker (DB_HOST=db, REDIS_HOST=redis). No requiere tenant ni token.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'redis' => $this->check(fn () => Redis::connection()->ping()),
        ];

        $ok = ! in_array(false, $checks, true);

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => array_map(fn (bool $v) => $v ? 'up' : 'down', $checks),
            'hosts' => ['database' => config('database.connections.pgsql.host'), 'redis' => config('database.redis.default.host')],
            'queue' => config('queue.default'),
            'cache' => config('cache.default'),
        ], $ok ? 200 : 503);
    }

    private function check(callable $fn): bool
    {
        try {
            $fn();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
