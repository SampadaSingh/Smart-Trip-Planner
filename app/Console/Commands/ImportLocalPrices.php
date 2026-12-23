<?php

namespace App\Console\Commands;

use App\Models\TravelPackage;
use App\Models\TravelPackageLocalPrice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Loads Nepali rates from a CSV file. Nothing is written unless every filled row is valid. */
class ImportLocalPrices extends Command
{
    private const HEADER = ['slug', 'name', 'days', 'min_npr', 'max_npr', 'source_name', 'source_url', 'checked_on'];

    protected $signature = 'catalog:local-prices {file : CSV file to read, or to write with --template}
        {--template : Write a CSV listing every package, ready to fill in}';

    protected $description = 'Import local (Nepali) package prices from a CSV file';

    public function handle(): int
    {
        return $this->option('template') ? $this->template() : $this->import();
    }

    private function template(): int
    {
        $file = @fopen($this->argument('file'), 'x');
        if ($file === false) {
            $this->error('Could not create the file. It is not overwritten if it already exists.');

            return self::FAILURE;
        }
        fputcsv($file, self::HEADER, escape: '');
        foreach (TravelPackage::with('localPrice')->orderBy('name')->orderBy('id')->get() as $package) {
            $price = $package->localPrice;
            fputcsv($file, [$package->slug, $package->name, $package->duration_days, $price?->min_npr, $price?->max_npr,
                $price?->source_name, $price?->source_url, $price?->checked_on->toDateString()], escape: '');
        }
        fclose($file);
        $this->info('Template written. Fill in min_npr, source_name and checked_on (YYYY-MM-DD); leave other rows empty.');

        return self::SUCCESS;
    }

    private function import(): int
    {
        $file = is_readable($this->argument('file')) ? fopen($this->argument('file'), 'r') : false;
        // Spreadsheet programs often add a byte order mark before the first column name.
        $header = $file ? array_map(fn ($name) => trim((string) $name, "\xEF\xBB\xBF "), fgetcsv($file, escape: '') ?: []) : [];
        if (array_diff(['slug', 'min_npr', 'source_name', 'checked_on'], $header)) {
            $this->error('The file must be readable and have the columns slug, min_npr, source_name and checked_on.');

            return self::INVALID;
        }
        $ids = TravelPackage::pluck('id', 'slug');
        $rows = $errors = [];
        for ($line = 2; ($values = fgetcsv($file, escape: '')) !== false; $line++) {
            $row = array_map(fn ($value) => trim((string) $value) ?: null, array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), '')));
            if (($row['min_npr'] ?? null) === null) {
                continue;
            }
            $validator = Validator::make($row, TravelPackageLocalPrice::rules());
            if (! isset($ids[$row['slug']])) {
                $errors[] = "Line {$line}: no package with slug \"{$row['slug']}\".";
            } elseif ($validator->fails()) {
                $errors[] = "Line {$line}: ".implode(' ', $validator->errors()->all());
            } else {
                $rows[$ids[$row['slug']]] = $validator->validated();
            }
        }
        fclose($file);
        if ($errors) {
            array_map($this->error(...), $errors);
            $this->error('Nothing was imported.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($rows) {
            foreach ($rows as $id => $data) {
                TravelPackageLocalPrice::updateOrCreate(['travel_package_id' => $id], $data);
            }
        });
        $this->info(count($rows).' local prices saved.');

        return self::SUCCESS;
    }
}
