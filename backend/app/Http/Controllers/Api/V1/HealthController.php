<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends Controller
{
    /**
     * Public liveness check. Reports whether the database answers; never exposes error details.
     */
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            $database = 'ok';
        } catch (Throwable) {
            $database = 'unavailable';
        }

        return response()->json(
            ['data' => ['status' => $database === 'ok' ? 'ok' : 'degraded', 'database' => $database]],
            $database === 'ok' ? 200 : 503,
        );
    }
}
