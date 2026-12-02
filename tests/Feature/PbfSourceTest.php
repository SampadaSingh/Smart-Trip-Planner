<?php

namespace Tests\Feature;

use App\Services\Geographic\GeographicException;
use App\Services\Geographic\PbfSource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PbfSourceTest extends TestCase
{
    public function test_download_is_checksum_verified_and_the_completed_stream_is_reused(): void
    {
        Storage::fake('local');
        config(['osm-pbf.directory' => Storage::disk('local')->path('pbf')]);
        Http::preventStrayRequests();
        Http::fake(['https://download.geofabrik.de/asia/nepal-latest.osm.pbf.md5' => Http::response(md5('synthetic-pbf').'  nepal-latest.osm.pbf')]);
        Process::fake(function ($process) {
            $command = $process->command;
            if (in_array('--output', $command, true)) {
                file_put_contents($command[array_search('--output', $command, true) + 1], 'synthetic-pbf');
            } else {
                copy(base_path('tests/Fixtures/osm-pbf.ndjson'), $command[3]);
            }

            return Process::result();
        });
        $source = app(PbfSource::class);
        $first = $source->prepare('NP', null, false, config('geographic.categories'));
        $again = $source->prepare('NP', null, false, config('geographic.categories'));
        $this->assertSame($first, $again);
        $this->assertSame(hash('sha256', 'synthetic-pbf'), $first['pbf_sha256']);
        $this->assertFileExists($first['path']);
        Http::assertSentCount(1);
        Process::assertRanTimes(fn () => true, 2);
    }

    public function test_bad_download_checksum_never_reaches_extraction(): void
    {
        Storage::fake('local');
        config(['osm-pbf.directory' => Storage::disk('local')->path('pbf')]);
        Http::fake(['https://download.geofabrik.de/asia/nepal-latest.osm.pbf.md5' => Http::response(str_repeat('0', 32))]);
        Process::fake(function ($process) {
            $command = $process->command;
            file_put_contents($command[array_search('--output', $command, true) + 1], 'bad-pbf');

            return Process::result();
        });
        try {
            app(PbfSource::class)->prepare('NP', null, false, config('geographic.categories'));
            $this->fail('Checksum mismatch was accepted.');
        } catch (GeographicException $exception) {
            $this->assertStringContainsString('checksum mismatch', $exception->getMessage());
        }
        $this->assertFileDoesNotExist(config('osm-pbf.directory').'/NP/region.osm.pbf');
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_local_files_do_not_trigger_downloads_and_missing_files_fail_cleanly(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        config(['osm-pbf.directory' => Storage::disk('local')->path('pbf')]);
        try {
            app(PbfSource::class)->prepare('NP', 'missing.osm.pbf', false, []);
            $this->fail('Missing file accepted.');
        } catch (GeographicException $exception) {
            $this->assertStringContainsString('readable local', $exception->getMessage());
        }
        Http::assertNothingSent();
    }
}
