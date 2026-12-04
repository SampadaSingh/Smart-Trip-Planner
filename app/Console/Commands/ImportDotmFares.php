<?php

namespace App\Console\Commands;

use App\Services\Planning\DotmFareImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportDotmFares extends Command
{
    protected $signature = 'transport:import-dotm {--file= : Previously downloaded DoTM HTML page}
        {--effective-from= : Confirmed Gregorian effective date (requires publication date and notice URL)}
        {--publication-date= : Confirmed Gregorian publication date}
        {--notice-url= : DoTM notice reviewed against the finder rows}
        {--confirm-ids= : Comma-separated DoTM row IDs individually checked against the notice}';

    protected $description = 'Import DoTM passenger fare finder rows; leave applicability pending unless independently confirmed.';

    public function handle(DotmFareImporter $importer): int
    {
        $effective = $this->option('effective-from');
        $published = $this->option('publication-date');
        $notice = $this->option('notice-url');
        $idsOption = $this->option('confirm-ids');
        if (($effective || $published || $notice || $idsOption)
            && (! $effective || ! $published || ! $notice || ! $idsOption
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $effective)
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $published)
                || ! checkdate((int) substr($effective, 5, 2), (int) substr($effective, 8, 2), (int) substr($effective, 0, 4))
                || ! checkdate((int) substr($published, 5, 2), (int) substr($published, 8, 2), (int) substr($published, 0, 4))
                || ! preg_match('~^https://(?:www\.)?dotm\.gov\.np/content/[^\s]+$~D', $notice)
                || ! preg_match('/^[1-9]\d*(?:,[1-9]\d*)*$/D', $idsOption))) {
            $this->error('Confirmation requires valid dates, an official notice URL, and individually reviewed --confirm-ids.');

            return self::FAILURE;
        }
        try {
            if ($path = $this->option('file')) {
                $html = file_get_contents($path);
                if ($html === false) {
                    throw new \RuntimeException('The supplied HTML file could not be read.');
                }
            } else {
                $response = Http::timeout(30)->withHeaders(['User-Agent' => config('geographic.user_agent')])->get(DotmFareImporter::SOURCE_URL);
                $response->throw();
                $html = $response->body();
            }
            $rows = $importer->parse($html);
            $ids = $idsOption ? array_values(array_unique(explode(',', $idsOption))) : [];
            if (array_diff($ids, array_column($rows, 'source_record_id'))) {
                throw new \InvalidArgumentException('A confirmed row ID is absent from the DoTM finder snapshot.');
            }
            $counts = $importer->import($rows, $effective, $published, $notice, $ids);
            $this->info('DoTM passenger rows: '.count($rows).'; created '.$counts['created'].', unchanged '.$counts['unchanged'].', superseded '.$counts['superseded'].'.');
            if (! $effective) {
                $this->warn('Effective date is absent from the finder page. Imported rows remain pending and cannot override estimates.');
            }

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Log::error('DoTM fare import failed; existing fares retained.', ['message' => $exception->getMessage()]);
            $this->error('DoTM import failed; existing fares retained: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
