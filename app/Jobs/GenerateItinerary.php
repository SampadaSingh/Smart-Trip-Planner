<?php

namespace App\Jobs;

use App\Services\Geographic\GeographicException;
use App\Services\Planning\GenerationInterrupted;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateItinerary implements ShouldQueue
{
    use Queueable;

    // A fourth reservation can close a run after three interrupted attempts.
    public int $tries = 4;

    public int $timeout;

    public function __construct(public int $tripId, public int $runId)
    {
        $this->timeout = (int) config('planner.queue.timeout');
    }

    public function handle(ItineraryGenerationRuns $runs, ItineraryGenerator $generator): void
    {
        $claim = $runs->claim($this->tripId, $this->runId);
        if ($claim === null) {
            return;
        }
        try {
            // The last attempt accepts estimated travel times instead of failing because a road service is down.
            $input = $claim->input_snapshot + ['allow_estimates' => $claim->attempts >= ItineraryGenerationRuns::MAX_ATTEMPTS];
            $result = $generator->generate($input, fn (string $stage) => $runs->heartbeat($claim, $stage));
            $runs->heartbeat($claim, 'saving');
            $runs->complete($claim, $result);
        } catch (GenerationInterrupted $exception) {
            // Does nothing when the run was cancelled or another worker owns it.
            $runs->complete($claim, ['status' => 'failed', 'diagnostics' => ['reasons' => [['code' => $exception->getMessage()]]]]);
        } catch (GeographicException $exception) {
            $delay = min(60, max(5 * $claim->attempts, $exception->retryAfter ?? 0));
            if ($runs->retryProvider($claim, $delay)) {
                $this->release($delay);
            }
        } catch (Throwable $exception) {
            report($exception);
            $runs->complete($claim, ['status' => 'failed', 'diagnostics' => ['reasons' => [['code' => 'generation_error']]]]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Itinerary generation job stopped.', ['run_id' => $this->runId, 'trip_id' => $this->tripId, 'error' => $exception?->getMessage()]);
        app(ItineraryGenerationRuns::class)->queueExhausted($this->tripId, $this->runId);
    }
}
