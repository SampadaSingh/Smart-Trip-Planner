<?php

namespace App\Console\Commands;

use App\Services\Geographic\DataQualityScoreService;
use Illuminate\Console\Command;

class RecomputeGeographicScores extends Command
{
    protected $signature = 'catalog:recompute-scores';

    protected $description = 'Recompute completeness and quality scores for all destinations and attractions';

    public function handle(DataQualityScoreService $scores): int
    {
        $counts = $scores->recomputeAll();
        $this->info(sprintf(
            'Recomputed quality scores for %d destinations and %d attractions.',
            $counts['destinations'],
            $counts['attractions']
        ));

        return self::SUCCESS;
    }
}
