<?php

namespace App\Services\Planning;

use App\Models\TransportMode;
use App\Models\TransportRouteFare;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

final class DotmFareImporter
{
    public const SOURCE_URL = 'https://www.dotm.gov.np/pages/find-rental-rates/';

    public function parse(string $html): array
    {
        if (strlen($html) > 5_000_000 || ! preg_match('/\bvar\s+passengerData\s*=\s*\[(.*?)\]\s*;/su', $html, $match)) {
            throw new InvalidArgumentException('DoTM passenger data array is missing or the page is too large.');
        }
        $raw = $match[1];
        $json = preg_replace('/([{,]\s*)([A-Za-z_][A-Za-z0-9_]*)\s*:/u', '$1"$2":', $raw);
        $json = preg_replace('/,\s*([}\]])/u', '$1', $json);
        try {
            $rows = json_decode('['.$json.']', true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('DoTM passenger data is not in the expected literal format.', 0, $exception);
        }
        if (! is_array($rows) || count($rows) < 200 || count($rows) > 1000) {
            throw new InvalidArgumentException('DoTM passenger row count is outside the expected range.');
        }
        $parsed = [];
        foreach ($rows as $row) {
            if (! is_array($row) || array_diff(array_keys($row), ['id', 'origin', 'destination', 'route', 'distance', 'oldfare', 'normalfare', 'deluxefare', 'superdeluxefare'])
                || count($row) !== 9) {
                throw new InvalidArgumentException('DoTM passenger row structure changed.');
            }
            $id = (string) $row['id'];
            $origin = trim((string) $row['origin']);
            $destination = trim((string) $row['destination']);
            $route = trim((string) $row['route']);
            if (! preg_match('/^[1-9][0-9]{0,5}$/D', $id) || isset($parsed[$id]) || $origin === '' || $destination === '' || $route === ''
                || mb_strlen($origin) > 150 || mb_strlen($destination) > 150 || mb_strlen($route) > 500) {
                throw new InvalidArgumentException('DoTM passenger route identity is missing, duplicated or too long.');
            }
            $distance = $this->decimal($row['distance'], true);
            if ($distance === null || (float) $distance > 10000) {
                throw new InvalidArgumentException('DoTM passenger route distance is invalid.');
            }
            $normal = $this->decimal($row['normalfare'], true);
            if ($normal === null) {
                throw new InvalidArgumentException('DoTM normal passenger fare is missing.');
            }
            $values = [
                'source_record_id' => $id, 'origin' => $origin, 'origin_key' => self::key($origin),
                'destination' => $destination, 'destination_key' => self::key($destination),
                'route_details' => $route, 'distance_km' => $distance,
                'previous_fare' => $this->decimal($row['oldfare'], false), 'normal_fare' => $normal,
                'deluxe_fare' => $this->decimal($row['deluxefare'], false),
                'super_deluxe_fare' => $this->decimal($row['superdeluxefare'], false),
            ];
            $values['content_hash'] = hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $parsed[$id] = $values;
        }

        return array_values($parsed);
    }

    public function import(array $rows, ?string $effectiveFrom = null, ?string $publicationDate = null, ?string $noticeUrl = null, array $confirmedIds = []): array
    {
        return DB::transaction(function () use ($rows, $effectiveFrom, $publicationDate, $noticeUrl, $confirmedIds) {
            $bus = TransportMode::where('mode_code', 'public-bus')->firstOrFail();
            $counts = ['created' => 0, 'unchanged' => 0, 'superseded' => 0];
            foreach ($rows as $row) {
                $confirm = $effectiveFrom !== null && in_array($row['source_record_id'], $confirmedIds, true);
                $identity = ['transport_mode_id' => $bus->id, 'source_record_id' => $row['source_record_id'], 'content_hash' => $row['content_hash']];
                $existing = TransportRouteFare::where($identity)->first();
                if ($existing) {
                    $changes = ['last_verified_at' => today()->toDateString()];
                    if ($confirm && $existing->validity_status === 'pending') {
                        $changes += ['validity_status' => 'confirmed', 'effective_from' => $effectiveFrom,
                            'source_publication_date' => $publicationDate, 'source_notice_url' => $noticeUrl];
                    }
                    $existing->update($changes);
                    $counts['unchanged']++;

                    continue;
                }
                $counts['superseded'] += TransportRouteFare::where('transport_mode_id', $bus->id)
                    ->where('source_record_id', $row['source_record_id'])
                    ->where('validity_status', '!=', 'superseded')
                    ->update(['validity_status' => 'superseded', 'is_active' => false]);
                TransportRouteFare::create($identity + $row + [
                    'currency' => 'NPR', 'fare_basis' => 'per_person', 'evidence_type' => 'official',
                    'validity_status' => $confirm ? 'confirmed' : 'pending',
                    'source_name' => 'Department of Transport Management, Nepal',
                    'source_url' => self::SOURCE_URL, 'source_notice_url' => $confirm ? $noticeUrl : null,
                    'source_publication_date' => $confirm ? $publicationDate : null,
                    'effective_from' => $confirm ? $effectiveFrom : null, 'last_verified_at' => today()->toDateString(),
                ]);
                $counts['created']++;
            }
            $counts['superseded'] += TransportRouteFare::where('transport_mode_id', $bus->id)
                ->whereNotIn('source_record_id', array_column($rows, 'source_record_id'))
                ->where('validity_status', 'confirmed')
                ->update(['validity_status' => 'superseded', 'is_active' => false]);

            return $counts;
        }, 3);
    }

    public static function key(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }

    private function decimal(mixed $value, bool $positive): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException('DoTM fare contains an invalid number.');
        }
        $text = trim((string) $value);
        if (! preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $text) || ($positive && (float) $text <= 0)) {
            throw new InvalidArgumentException('DoTM fare contains an invalid number.');
        }

        return number_format((float) $text, 2, '.', '');
    }
}
