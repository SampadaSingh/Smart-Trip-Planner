<?php

namespace App\Jobs;

use App\Models\OsmImportRun;
use App\Services\Geographic\GeographicException;
use App\Services\Geographic\OpenStreetMapImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class ImportOsmPlacesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 75;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public bool $failOnTimeout = true;

    public function __construct(public int $runId) {}

    public function handle(OpenStreetMapImportService $imports): void
    {
        $run = OsmImportRun::findOrFail($this->runId);
        try {
            $imports->execute($run);
        } catch (Throwable $exception) {
            $run->refresh();
            // Completed chunks remain durable. Resume a partial run through a new manual run/history entry.
            if ($run->status === 'partial' || $exception instanceof ValidationException || $exception instanceof InvalidArgumentException
                || ($exception instanceof GeographicException && ! in_array($exception->status, [429, 502, 503, 504], true))) {
                $this->fail($exception);

                return;
            }
            $run->update(['status' => 'retrying', 'heartbeat_at' => now(), 'finished_at' => null]);
            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $run = OsmImportRun::find($this->runId);
        if ($run !== null && $run->status !== 'succeeded') {
            $committed = ($run->counters['created'] ?? 0) + ($run->counters['updated'] ?? 0);
            $counters = $run->counters ?? [];
            $counters['failed'] = max(1, $counters['failed'] ?? 0);
            $run->update(['status' => $committed > 0 ? 'partial' : 'failed', 'counters' => $counters, 'error' => $run->error ?? 'The queued import stopped. Review the bounded scope and retry.', 'heartbeat_at' => now(), 'finished_at' => now()]);
        }
    }
}
