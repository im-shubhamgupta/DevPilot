<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class DbCheckController extends Controller
{
    /**
     * Local-only database connection check for debugging the dev setup.
     *
     * Output: JSON with the host, port, database and user Laravel is using, the DB_HOST
     * the process received from Docker, and whether a query succeeded (with server version,
     * table count and query time). Never returns the password.
     * Errors: 404 outside the local environment; 503 with the driver's error message when
     * the database cannot be reached.
     */
    public function __invoke(): JsonResponse //Magic Method for Single Action Controllers
    {

        // die("stopp");
        abort_unless(app()->environment('local'), 404);

        $connection = config('database.default');
        $config = config("database.connections.{$connection}");

        $data = [
            'connection' => $connection,
            'host' => $config['host'] ?? null,
            'port' => $config['port'] ?? null,
            'database' => $config['database'] ?? null,
            'username' => $config['username'] ?? null,
            'docker_db_host' => getenv('DB_HOST') ?: null,
        ];

        $started = microtime(true);

        try {
            $data['server_version'] = DB::selectOne('SELECT VERSION() AS v')->v;
            $data['tables'] = count(DB::select('SHOW TABLES'));
            $data['query_ms'] = round((microtime(true) - $started) * 1000, 1);
            $data['status'] = 'connected';

            return response()->json(['data' => $data]);
        } catch (Throwable $e) {
            $data['status'] = 'failed';
            $data['error'] = $e->getMessage();

            return response()->json(['data' => $data], 503);
        }
    }
}
