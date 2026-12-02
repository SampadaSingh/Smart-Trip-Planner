<?php

namespace App\Jobs;

use App\Services\Geographic\GeographicException;
use App\Services\Planning\ItineraryGenerationRuns;
use App\Services\Planning\ItineraryGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateItinerary implements ShouldQueue
{
    use Queueable;

    // A fourth reservation can close a run after three interrupted attempts.
    public int $tries = 4;

    public int $timeout = 75;

    public function __construct(public int $tripId, public int $runId) {}

    public function handle(ItineraryGenerationRuns $runs, ItineraryGenerator $generator): void
    {
        $claim = $runs->claim($this->tripId, $this->runId);
        if ($claim === null) {
            return;
        }
        try {
            $result = $generator->generate($claim->input_snapshot);
            $runs->complete($claim, $result);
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
        app(ItineraryGenerationRuns::class)->queueExhausted($this->tripId, $this->runId);
    }
}
