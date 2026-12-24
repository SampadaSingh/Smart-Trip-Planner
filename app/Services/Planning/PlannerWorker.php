<?php

namespace App\Services\Planning;

use App\Models\GenerationRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

/** Knows whether something is consuming the itineraries queue, and can start a short-lived worker when nothing is. */
class PlannerWorker
{
    private const SEEN = 'planner:worker-seen';

    private const STARTING = 'planner:worker-starting';

    private int $reported = 0;

    /** Called from the worker's own loop. */
    public function seen(): void
    {
        if ($this->reported === 0) {
            Cache::forget(self::STARTING);
        }
        if (now()->getTimestamp() - $this->reported >= 5) {
            $this->reported = now()->getTimestamp();
            Cache::put(self::SEEN, $this->reported, 3600);
        }
    }

    /** Called when any worker process stops. Only one that served this queue has anything to take back. */
    public function gone(): void
    {
        if ($this->reported !== 0) {
            $this->reported = 0;
            Cache::forget(self::SEEN);
        }
    }

    /** A worker does not loop while it plans, so a run with a live lease counts as well. */
    public function alive(): bool
    {
        return now()->getTimestamp() - (int) Cache::get(self::SEEN, 0) <= (int) config('planner.worker.alive_for')
            || GenerationRun::where('status', GenerationRun::PROCESSING)->where('lease_until', '>', now())->exists();
    }

    /** Start a worker if none is running and this installation allows it. */
    public function ensure(): bool
    {
        if (! config('planner.worker.auto_start') || $this->alive() || ! Cache::add(self::STARTING, true, 15)) {
            return false;
        }
        try {
            $this->start();

            return true;
        } catch (Throwable $exception) {
            // The run stays queued and visible; its notice says that the planner is not running.
            Log::error('The itinerary worker could not be started.', ['error' => $exception->getMessage()]);

            return false;
        }
    }

    /** Runs apart from this request, on the same queue and with the same limits as a permanent worker. */
    protected function start(): void
    {
        $php = config('planner.worker.php') ?: (new PhpExecutableFinder)->find(false);
        if (! $php) {
            throw new \RuntimeException('No PHP command line binary was found. Set PLANNER_PHP_BINARY.');
        }
        $command = implode(' ', array_map(escapeshellarg(...), [$php, base_path('artisan'), 'queue:work', 'itineraries', '--stop-when-empty', '--sleep=0',
            '--timeout='.config('planner.queue.timeout'), '--max-time=600']));
        $log = escapeshellarg(storage_path('logs/itinerary-worker.log'));
        $process = PHP_OS_FAMILY === 'Windows'
            ? popen('start "" /B '.$command.' >> '.$log.' 2>&1', 'r')
            : popen('nohup '.$command.' >> '.$log.' 2>&1 &', 'r');
        if ($process === false) {
            throw new \RuntimeException('The worker process was refused by the system.');
        }
        pclose($process);
    }
}
