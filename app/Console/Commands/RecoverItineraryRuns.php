<?php

namespace App\Console\Commands;

use App\Services\Planning\ItineraryGenerationRuns;
use Illuminate\Console\Command;

class RecoverItineraryRuns extends Command
{
    protected $signature = 'itineraries:recover';

    protected $description = 'Requeue or fail itinerary requests whose job was lost or whose worker stopped';

    public function handle(ItineraryGenerationRuns $runs): int
    {
        $this->info('Waiting itinerary requests checked: '.$runs->recoverAll());

        return self::SUCCESS;
    }
}
