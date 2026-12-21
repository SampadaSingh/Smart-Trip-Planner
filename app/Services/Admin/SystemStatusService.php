<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Read-only health checks for the admin workspace. Results never include
 * credentials, connection strings, payloads or exception messages.
 */
class SystemStatusService
{
    public function database(): array
    {
        $connection = DB::connection();

        try {
            $started = microtime(true);
            $connection->select('select 1');

            return ['ok' => true, 'driver' => $connection->getDriverName(), 'database' => $connection->getDatabaseName(), 'latency_ms' => round((microtime(true) - $started) * 1000, 1)];
        } catch (Throwable) {
            return ['ok' => false, 'driver' => $connection->getDriverName(), 'database' => null, 'latency_ms' => null];
        }
    }

    public function migrations(): array
    {
        try {
            $migrator = app('migrator');
            if (! $migrator->repositoryExists()) {
                return ['ok' => false, 'ran' => 0, 'pending' => [], 'total' => 0];
            }
            $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
            $ran = $migrator->getRepository()->getRan();
            $pending = array_values(array_diff($files, $ran));

            return ['ok' => $pending === [], 'ran' => count($ran), 'pending' => $pending, 'total' => count($files)];
        } catch (Throwable) {
            return ['ok' => false, 'ran' => 0, 'pending' => [], 'total' => 0];
        }
    }

    public function queue(): array
    {
        $default = (string) config('queue.default');
        $driver = (string) config("queue.connections.{$default}.driver", $default);
        $table = config("queue.connections.{$default}.table", 'jobs');
        $pending = null;
        $oldest = null;

        try {
            if ($driver === 'database' && Schema::hasTable($table)) {
                $pending = DB::table($table)->count();
                $oldestTimestamp = DB::table($table)->min('available_at');
                $oldest = $oldestTimestamp ? now()->setTimestamp((int) $oldestTimestamp) : null;
            }
        } catch (Throwable) {
            $pending = null;
        }

        return ['connection' => $default, 'driver' => $driver, 'pending' => $pending, 'oldest_available_at' => $oldest];
    }

    public function failedJobs(int $limit = 5): array
    {
        $table = config('queue.failed.table', 'failed_jobs');

        try {
            if (! Schema::hasTable($table)) {
                return ['available' => false, 'count' => 0, 'recent' => collect()];
            }

            $recent = DB::table($table)->select(['id', 'queue', 'failed_at', 'exception'])
                ->latest('failed_at')->limit($limit)->get()
                // Only the exception class: messages and traces can contain query bindings or payload data.
                ->map(fn ($job) => (object) ['id' => $job->id, 'queue' => $job->queue, 'failed_at' => $job->failed_at,
                    'exception' => Str::of((string) $job->exception)->before("\n")->match('/^[A-Za-z0-9_\\\\]+/')->limit(120)->value() ?: 'Unknown']);

            return ['available' => true, 'count' => DB::table($table)->count(), 'recent' => $recent];
        } catch (Throwable) {
            return ['available' => false, 'count' => 0, 'recent' => collect()];
        }
    }

    public function cache(): array
    {
        $store = (string) config('cache.default');

        try {
            $key = 'admin-health-'.Str::random(12);
            Cache::put($key, 'ok', 10);
            $ok = Cache::get($key) === 'ok';
            Cache::forget($key);

            return ['store' => $store, 'ok' => $ok];
        } catch (Throwable) {
            return ['store' => $store, 'ok' => false];
        }
    }

    public function storage(): array
    {
        return [
            ['label' => 'storage/ writable', 'ok' => is_writable(storage_path())],
            ['label' => 'storage/logs writable', 'ok' => is_writable(storage_path('logs'))],
            ['label' => 'bootstrap/cache writable', 'ok' => is_writable(base_path('bootstrap/cache'))],
            ['label' => 'public/storage link present', 'ok' => file_exists(public_path('storage'))],
        ];
    }

    /** Provider configuration with hosts only; keys are reported as configured or not, never shown. */
    public function providers(): array
    {
        $host = fn (?string $url) => $url ? (parse_url($url, PHP_URL_HOST) ?: 'Configured') : 'Not configured';
        $providers = config('geographic.providers', []);

        return [
            ['label' => 'Geocoder driver', 'value' => (string) config('geographic.drivers.geocoder')],
            ['label' => 'Router driver', 'value' => (string) config('geographic.drivers.router')],
            ['label' => 'Map renderer / tiles', 'value' => config('geographic.tiles.renderer').' / '.config('geographic.tiles.provider')],
            ['label' => 'MapTiler API key', 'value' => filled(config('geographic.tiles.api_key')) ? 'Configured' : 'Not configured'],
            ['label' => 'Geographic contact', 'value' => filled(config('geographic.contact')) ? 'Configured' : 'Not configured'],
            ['label' => 'Overpass host', 'value' => $host($providers['overpass']['url'] ?? null)],
            ['label' => 'Nominatim host', 'value' => $host($providers['nominatim']['url'] ?? null)],
            ['label' => 'OSRM host (driving)', 'value' => $host($providers['osrm']['url'] ?? null)],
            ['label' => 'OSRM host (foot)', 'value' => $host($providers['osrm_foot']['url'] ?? null)],
            ['label' => 'Mail transport', 'value' => (string) config('mail.default')],
        ];
    }
}
