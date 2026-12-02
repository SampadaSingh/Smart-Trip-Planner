<?php

namespace App\Services\Geographic;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

class PbfSource
{
    public function checkDependencies(): void
    {
        $this->process([config('osm-pbf.python'), '-c', 'import osmium; print("pyosmium ready")'], 30);
        $this->process([config('osm-pbf.curl'), '--version'], 30);
    }

    public function prepare(string $region, ?string $file, bool $refresh, array $categories): array
    {
        $source = config('osm-pbf.regions.'.$region);
        if (! is_array($source)) {
            throw new GeographicException('Unsupported PBF region. Configured region: NP.', 422);
        }
        $directory = config('osm-pbf.directory').'/'.$region;
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new GeographicException('Cannot create the private PBF directory.');
        }
        if ($file !== null) {
            $pbf = realpath($file);
            if (! $pbf || ! is_file($pbf) || ! str_ends_with(strtolower($pbf), '.osm.pbf')) {
                throw new GeographicException('--file must be a readable local .osm.pbf snapshot.', 422);
            }
        } else {
            $pbf = $directory.'/region.osm.pbf';
            if ($refresh || ! is_file($pbf)) {
                $url = $source['url'];
                $checksum = trim(Http::withUserAgent(config('geographic.user_agent'))->connectTimeout(10)->timeout(30)->withoutRedirecting()->get($url.'.md5')->throw()->body());
                if (! preg_match('/^([a-f0-9]{32})(?:\s|$)/i', $checksum, $match)) {
                    throw new GeographicException('The extract checksum response is invalid.');
                }
                $partial = $pbf.'.part';
                // curl resumes a partial file. A changed upstream snapshot fails its checksum safely.
                $this->process([config('osm-pbf.curl'), '--fail', '--location', '--proto', '=https', '--proto-redir', '=https', '--max-redirs', '3', '--connect-timeout', '15', '--max-time', '7200', '--max-filesize', (string) config('osm-pbf.max_bytes'), '--retry', '2', '--continue-at', '-', '--output', $partial, $url], 7300);
                if (! hash_equals(strtolower($match[1]), hash_file('md5', $partial))) {
                    throw new GeographicException('PBF checksum mismatch. Remove the exact region.osm.pbf.part file and retry; the upstream snapshot may have changed.');
                }
                if (! rename($partial, $pbf)) {
                    throw new GeographicException('Cannot finalize the downloaded PBF.');
                }
            }
        }
        if (filesize($pbf) === 0 || filesize($pbf) > config('osm-pbf.max_bytes')) {
            throw new GeographicException('PBF file is empty or exceeds the configured byte limit.', 422);
        }
        $hash = hash_file('sha256', $pbf);
        $rules = ['categories' => $categories, 'bounds' => $source['bounds']];
        $key = $hash.'-'.substr(hash('sha256', json_encode($rules, JSON_THROW_ON_ERROR)), 0, 16);
        $stream = $directory.'/'.$key.'.ndjson';
        if (! is_file($stream)) {
            file_put_contents($stream.'.config.json', json_encode($rules, JSON_THROW_ON_ERROR));
            try {
                $this->process([config('osm-pbf.python'), base_path('scripts/osm/extract.py'), $pbf, $stream, $stream.'.config.json'], 14400);
            } finally {
                if (is_file($stream.'.locations')) {
                    unlink($stream.'.locations');
                }
            }
        }

        return ['path' => $stream, 'sha256' => hash_file('sha256', $stream), 'pbf_sha256' => $hash, 'source_url' => $file ? null : $source['url'], 'region' => $region];
    }

    private function process(array $command, int $timeout): void
    {
        $process = Process::path(base_path())->timeout($timeout)->run($command);
        if (! $process->successful()) {
            throw new GeographicException('PBF tool failed. Install scripts/osm/requirements.txt and check OSM_PBF_PYTHON/OSM_PBF_CURL. '.mb_substr($process->errorOutput(), -1000));
        }
    }
}
