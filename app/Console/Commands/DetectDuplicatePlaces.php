<?php

namespace App\Console\Commands;

use App\Services\Geographic\PlaceMatchingService;
use Illuminate\Console\Command;

class DetectDuplicatePlaces extends Command
{
    protected $signature = 'catalog:detect-duplicates
        {--dry-run : Report duplicate candidates without writing to place_duplicate_candidates}';

    protected $description = 'Scan destinations and attractions for duplicate or conflicting place candidates';

    public function handle(PlaceMatchingService $matcher): int
    {
        $result = $matcher->scanAndRecordCandidates(! (bool) $this->option('dry-run'));
        $this->info(sprintf(
            'Scanned %d destinations and %d attractions; %d candidate pair(s) identified.',
            $result['scanned_destinations'],
            $result['scanned_attractions'],
            $result['candidates_found']
        ));

        return self::SUCCESS;
    }
}
