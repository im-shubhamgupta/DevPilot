<?php

declare(strict_types=1);

namespace App\Services\Settings;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Facts about the running backend for the Settings page, read live (never typed by hand).
 * Passwords and keys (DB_PASSWORD, APP_KEY, ...) are never returned, not even when unlocked.
 */
class SystemInfo
{
    /**
     * Versions and environment. Shown to admins without a password.
     *
     * @return array{backend: string, laravel: string, php: string, database: array{engine: string, version: string}, environment: string, debug: bool, timezone: string}
     */
    public function about(): array
    {
        return [
            'backend' => 'Laravel',
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'database' => [
                'engine' => (string) config('database.connections.'.config('database.default').'.driver'),
                'version' => $this->databaseVersion(),
            ],
            'environment' => (string) app()->environment(),
            'debug' => (bool) config('app.debug'),
            'timezone' => (string) config('app.timezone'),
        ];
    }

    /**
     * Connection details and server paths. Shown only after the password is re-entered.
     *
     * @return array{database: array{host: string, port: string, name: string, username: string}, paths: array<string, string>}
     */
    public function confidential(): array
    {
        $db = (array) config('database.connections.'.config('database.default'));

        return [
            'database' => [
                'host' => (string) ($db['host'] ?? ''),
                'port' => (string) ($db['port'] ?? ''),
                'name' => (string) ($db['database'] ?? ''),
                'username' => (string) ($db['username'] ?? ''),
            ],
            'paths' => [
                'application' => base_path(),
                'storage' => storage_path(),
                'logbook_vaults' => (string) config('filesystems.disks.logbook.root'),
                'logs' => storage_path('logs'),
            ],
        ];
    }

    /** Server version as reported by the database, or "unavailable" when it does not answer. */
    private function databaseVersion(): string
    {
        try {
            return (string) (DB::selectOne('SELECT VERSION() AS version')->version ?? 'unknown');
        } catch (Throwable) {
            return 'unavailable';
        }
    }
}
