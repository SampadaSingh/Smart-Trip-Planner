<?php

namespace App\Services\Geographic;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class WikidataCatalogProvider
{
    public const ENDPOINT = 'https://query.wikidata.org/sparql';

    private const MAX_BINDINGS = 1000;

    // Direct classes keep this query bounded; Wikidata subclass paths time out on the public endpoint.
    public const QUERY = <<<'SPARQL'
SELECT ?item ?type ?enLabel ?neLabel ?coord ?article ?image ?website ?geonames WHERE {
  VALUES ?type {
    wd:Q570116 wd:Q842402 wd:Q5393308 wd:Q180987
    wd:Q33506 wd:Q46169 wd:Q22698 wd:Q23397
    wd:Q174782 wd:Q16560 wd:Q35509 wd:Q44613 wd:Q6017969
  }
  ?item wdt:P17 wd:Q837;
        wdt:P625 ?coord;
        wdt:P31 ?type;
        rdfs:label ?enLabel.
  FILTER(LANG(?enLabel) = "en")
  OPTIONAL { ?item rdfs:label ?neLabel. FILTER(LANG(?neLabel) = "ne") }
  OPTIONAL {
    ?article schema:about ?item;
             schema:isPartOf <https://en.wikipedia.org/>.
  }
  OPTIONAL { ?item wdt:P18 ?image. }
  OPTIONAL { ?item wdt:P856 ?website. }
  OPTIONAL { ?item wdt:P1566 ?geonames. }
}
LIMIT 1000
SPARQL;

    public function snapshot(bool $refresh = false): string
    {
        $directory = config('catalog.wikidata_snapshot_directory', storage_path('app/catalog-snapshots'));
        $file = $directory.'/wikidata_nepal_'.now()->utc()->format('Y-m-d').'.json';

        if (! $refresh && is_file($file) && is_readable($file)) {
            return $file;
        }

        $response = Http::withHeaders([
            'User-Agent' => 'SmartTripPlanner/1.0 (https://github.com/SampadaSingh/Smart-Trip-Planner; Nepal catalog import)',
            'Accept' => 'application/sparql-results+json',
        ])->connectTimeout(10)
            ->timeout(55)
            ->retry([1000, 3000], 0, function (Throwable $exception): bool {
                return $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && in_array($exception->response->status(), [429, 500, 502, 503, 504], true));
            })
            ->asForm()
            ->post(self::ENDPOINT, [
                'query' => self::QUERY,
                'format' => 'json',
                'timeout' => 45000,
            ])->throw();

        $bindings = $response->json('results.bindings');
        if (! is_array($bindings)) {
            throw new RuntimeException('Wikidata did not return SPARQL JSON bindings.');
        }
        if (count($bindings) >= self::MAX_BINDINGS) {
            throw new RuntimeException('Wikidata query reached its 1,000-row safety limit; narrow the query before importing.');
        }

        $records = [];
        foreach ($bindings as $binding) {
            $record = $this->mapBinding($binding);
            if ($record !== null) {
                $records[$record['wikidata_id']] ??= $record;
            }
        }
        if ($records === []) {
            throw new RuntimeException('Wikidata returned no usable Nepal attractions.');
        }

        File::ensureDirectoryExists($directory);
        $temporary = tempnam($directory, 'wikidata_');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create Wikidata snapshot.');
        }
        try {
            file_put_contents($temporary, json_encode([
                'provider' => 'wikidata',
                'query' => self::QUERY,
                'retrieved_at' => now()->toIso8601String(),
                'response_bindings' => count($bindings),
                'records' => array_values($records),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if (! rename($temporary, $file)) {
                throw new RuntimeException('Unable to save Wikidata snapshot.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $file;
    }

    private function mapBinding(array $binding): ?array
    {
        $item = $this->value($binding, 'item');
        $name = $this->value($binding, 'enLabel');
        $coord = $this->value($binding, 'coord');
        if (! preg_match('#^https?://www\.wikidata\.org/entity/(Q\d+)$#', (string) $item, $id)
            || blank($name)
            || ! preg_match('/^Point\((-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)\)$/', (string) $coord, $point)) {
            return null;
        }

        $type = basename((string) $this->value($binding, 'type'));
        $category = match ($type) {
            'Q842402', 'Q5393308', 'Q180987' => 'temple',
            'Q33506' => 'museum',
            'Q46169', 'Q22698' => 'park',
            'Q23397' => 'lake',
            'Q35509' => 'cave',
            'Q44613' => 'monastery',
            'Q6017969' => 'viewpoint',
            default => 'heritage',
        };
        $geonames = $this->value($binding, 'geonames');
        $website = $this->httpsUrl($this->value($binding, 'website'));
        $article = $this->httpsUrl($this->value($binding, 'article'), 'en.wikipedia.org');
        $image = $this->httpsUrl($this->value($binding, 'image'), 'commons.wikimedia.org');

        return [
            'wikidata_id' => $id[1],
            'name' => $name,
            'local_name' => $this->value($binding, 'neLabel'),
            'latitude' => (float) $point[2],
            'longitude' => (float) $point[1],
            'coordinate_source' => 'wikidata',
            'category_slug' => $category,
            'place_type' => $category,
            'wikipedia' => $article,
            'commons_image_url' => $image,
            'website' => $website,
            'geonames_id' => $geonames !== null && ctype_digit($geonames) ? (int) $geonames : null,
            'source_url' => 'https://www.wikidata.org/wiki/'.$id[1],
            'source_license' => SourcePrecedenceService::DEFAULT_LICENSES['wikidata'],
        ];
    }

    private function value(array $binding, string $key): ?string
    {
        $value = $binding[$key]['value'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function httpsUrl(?string $value, ?string $host = null): ?string
    {
        if ($value === null) {
            return null;
        }
        $url = parse_url($value);
        if ($url === false || ! in_array($url['scheme'] ?? null, ['http', 'https'], true)
            || ! isset($url['host']) || ($host !== null && $url['host'] !== $host)) {
            return null;
        }

        return preg_replace('/^http:/', 'https:', $value);
    }
}
