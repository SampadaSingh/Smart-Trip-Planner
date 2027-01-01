<?php

namespace App\Services\Planning;

use App\Models\GenerationRun;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ItineraryProposalWriter
{
    /** Marks a stop taken from the map and not reviewed; pages show it as a short tag. */
    public const SUGGESTION_NOTE = 'Map suggestion from OpenStreetMap, not verified. Check access, opening hours and any entry fee locally.';

    public function __construct(private TrekItineraryWriter $treks) {}

    /** The caller holds the parent trip and run locks in a single transaction. */
    public function persist(GenerationRun $run, array $proposal): int
    {
        if (($proposal['kind'] ?? null) === 'trek') {
            return $this->treks->persist($run, $proposal);
        }
        $input = $run->input_snapshot;
        $number = 1 + (int) DB::table('itinerary_versions')->where('trip_id', $run->trip_id)->max('version_number');
        $meters = $seconds = 0;
        $matrix = $proposal['matrix'];
        $points = $proposal['points'];
        foreach ($proposal['timeline'] as $date => $events) {
            foreach ($events as $event) {
                if ($event['type'] !== 'travel') {
                    continue;
                }
                foreach ($this->pieces($matrix->leg($event['from'], $event['to'], $date), $event) as $piece) {
                    $meters += $piece['meters'] ?? 0;
                    $seconds += isset($piece['meters']) ? $piece['end'] - $piece['start'] : 0;
                    if ($piece['kind'] === 'transfer') {
                        // Hubs are places on the map too.
                        $points['hub-'.md5($piece['label'])] = ['label' => $this->hubTitle($piece), 'latitude' => $piece['latitude'], 'longitude' => $piece['longitude'], 'destination' => null];
                    }
                }
            }
        }
        $version = DB::table('itinerary_versions')->insertGetId([
            'trip_id' => $run->trip_id, 'version_number' => $number,
            'version_reason' => $proposal['version_reason'] ?? ($number === 1 ? 'initial' : 'regenerated'), 'status' => 'draft',
            'total_estimated_cost' => $this->money($proposal['validation']['total_cost_minor']),
            'currency' => $input['currency'], 'total_travel_minutes' => (int) ceil($seconds / 60),
            'total_distance_km' => round($meters / 1000, 2), 'created_by_user_id' => $run->requested_by_user_id,
            'feasibility_summary' => 'Validated against saved trip inputs, reviewed hours, mode-specific travel evidence and the priced budget scope.',
            'algorithm_summary_json' => json_encode([
                'generation_run_id' => $run->id, 'input_revision' => $run->input_revision,
                'algorithm_version' => $run->algorithm_version, 'provider' => $matrix->source,
                'matrix' => $proposal['matrix_evidence'], 'points' => $points,
                'days' => $proposal['days'], 'timeline' => $proposal['timeline'],
                'validation' => $proposal['validation'], 'locks' => $proposal['locks'] ?? [],
                'visit_durations' => $proposal['visit_durations'] ?? [],
                'stop_reasons' => $proposal['stop_reasons'] ?? [], 'stays' => $proposal['stays'] ?? [],
                'coverage' => $proposal['diagnostics']['coverage'] ?? [],
                'unplaced' => $proposal['unplaced'] ?? [], 'removed_by_you' => $proposal['removed_by_you'] ?? [],
                'optimization' => $proposal['optimization'] ?? null,
                'replan' => $proposal['replan'] ?? null,
            ], JSON_THROW_ON_ERROR),
        ]);
        $dayNumber = $sum = 0;
        foreach ($proposal['timeline'] as $date => $events) {
            $sum += $this->day($version, ++$dayNumber, $date, $events, $input, $proposal);
        }
        if ($sum !== $proposal['validation']['total_cost_minor']) {
            throw new LogicException('The itinerary estimates do not match the validated total.');
        }
        foreach (['weighted_scoring' => 'scoring', 'tsp_2opt' => 'optimized_routes', 'scheduler' => 'scheduling'] as $name => $key) {
            DB::table('algorithm_runs')->insert([
                'trip_id' => $run->trip_id, 'itinerary_version_id' => $version, 'algorithm_name' => $name,
                'input_summary_json' => json_encode(['generation_run_id' => $run->id, 'revision' => $run->algorithm_version], JSON_THROW_ON_ERROR),
                'output_summary_json' => json_encode($proposal['diagnostics'][$key] ?? [], JSON_THROW_ON_ERROR), 'status' => 'success',
            ]);
        }

        return $version;
    }

    private function day(int $version, int $number, string $date, array $events, array $input, array $proposal): int
    {
        $day = $proposal['days'][$date];
        $points = $proposal['points'];
        $zone = new DateTimeZone($input['timezone']);
        $dayId = DB::table('itinerary_days')->insertGetId([
            'itinerary_version_id' => $version, 'day_number' => $number, 'itinerary_date' => $date,
            'day_type' => $day['rest'] ? 'rest' : (! empty($day['transfer']) ? 'travel' : 'mixed'),
            'title' => $input['destinations'][$day['destination']]['label'] ?? 'Rest day',
            'start_time' => $day['start'], 'end_time' => $day['end'], 'notes' => $day['note'] ?? null,
        ]);
        $order = $cost = 0;
        $originTime = (new DateTimeImmutable($date.' '.$day['start'], $zone))->getTimestamp();
        $previous = $this->stop($dayId, ++$order, 'transport', $points[$day['origin']]['label'], $originTime, $originTime);
        $pending = null;
        $rates = array_column($input['rates'], null, 'id');
        foreach ($events as $index => $event) {
            if ($event['type'] === 'travel') {
                // Changes and meal stops on the way become stops of their own; the last piece arrives at the next stop.
                $leg = $proposal['matrix']->leg($event['from'], $event['to'], $date);
                $first = true;
                $ride = null;
                foreach ($this->pieces($leg, $event) as $piece) {
                    if (isset($piece['meters'])) {
                        $pending = $ride === null ? $piece : array_replace($piece, ['start' => $ride['start'], 'meters' => $ride['meters'] + $piece['meters'],
                            'seconds' => $ride['seconds'] + $piece['seconds']]);
                        $pending['first'] = $first;
                        $ride = null;

                        continue;
                    }
                    if ($piece['kind'] === 'pause') {
                        // The same vehicle continues, so the ride stays one leg around the stop.
                        $this->stop($dayId, ++$order, 'meal', $this->mealTitle($piece['start'], $zone).' on the way', $piece['start'], $piece['end'],
                            ['notes' => 'Long journeys usually stop to eat. The place and time depend on the vehicle.']);
                        $ride = $pending;

                        continue;
                    }
                    $stopId = $this->stop($dayId, ++$order, 'transport', $this->hubTitle($piece), $piece['start'], $piece['end'],
                        ['notes' => 'Allow time to find onward transport. Departures are not confirmed.']);
                    $cost += $this->leg($version, $dayId, $date, $previous, $stopId, $pending, $proposal, $rates, $input);
                    $first = false;
                    $previous = $stopId;
                    $pending = null;
                }

                continue;
            }
            if ($event['type'] === 'wait') {
                $this->stop($dayId, ++$order, 'rest', ($events[$index + 1]['type'] ?? null) === 'visit' ? 'Wait for opening' : 'Free time', $event['start'], $event['end']);

                continue;
            }
            if ($event['type'] === 'break') {
                $block = $day['breaks'][$event['id']] ?? [];
                $kind = $block['kind'] ?? 'meal';
                if ($kind === 'meal') {
                    $this->stop($dayId, ++$order, 'meal', $this->mealTitle($event['start'], $zone), $event['start'], $event['end'],
                        ['notes' => $this->mealNotes($day, $event, $input)]);

                    continue;
                }
                $stopId = $this->stop($dayId, ++$order, 'custom', $block['label'], $event['start'], $event['end'], ['is_optional' => true,
                    'notes' => $kind === 'sight' ? self::SUGGESTION_NOTE
                        : 'Unplanned time to walk around, rest or follow local advice.']);
                if ($pending !== null) {
                    $cost += $this->leg($version, $dayId, $date, $previous, $stopId, $pending, $proposal, $rates, $input);
                    $pending = null;
                }
                $previous = $stopId;

                continue;
            }
            $place = $input['attractions'][$event['id']];
            $stopId = $this->stop($dayId, ++$order, 'attraction', $place['label'], $event['start'], $event['end'], [
                'attraction_id' => DB::table('attractions')->where('id', $place['id'])->value('id'),
                'estimated_cost' => $this->money($place['cost_minor']),
                'is_optional' => $place['priority'] !== 'must_visit',
                'status' => $proposal['visit_statuses'][$event['id']] ?? 'planned',
                'notes' => ! empty($place['provisional']) ? mb_substr(implode(' ', $place['warnings'] ?? []), 0, 2000) : null,
            ]);
            if ($pending !== null) {
                $cost += $this->leg($version, $dayId, $date, $previous, $stopId, $pending, $proposal, $rates, $input);
                $pending = null;
            }
            $quantity = $place['fee_basis'] === 'per_person' ? $input['travelers'] : 1;
            $this->estimate($version, $dayId, 'entrance_fee', $place['label'], $quantity, $place['cost_minor'], $input['currency'], (string) $place['fee_source'], ! empty($place['provisional']));
            $cost += $place['cost_minor'];
            $previous = $stopId;
        }
        if ($pending !== null) {
            $stopId = $this->stop($dayId, ++$order, 'transport', $points[$pending['to']]['label'], $pending['end'], $pending['end']);
            $cost += $this->leg($version, $dayId, $date, $previous, $stopId, $pending, $proposal, $rates, $input);
        }
        if ($day['endpoint'] !== null && $date !== array_key_last($proposal['days'])) {
            $at = $events ? end($events)['end'] : $originTime;
            $lodging = $input['surroundings'][$day['endpoint']]['lodging'] ?? [];
            $this->stop($dayId, ++$order, 'overnight', ! empty($points[$day['endpoint']]['via']) ? $points[$day['endpoint']]['label']
                : 'Overnight in '.($input['destinations'][$day['endpoint']]['label'] ?? $points[$day['endpoint']]['label']), $at, $at,
                ['notes' => 'Dinner and lodging are arranged by you and not in the estimate.'
                    .($lodging ? ' Mapped lodging nearby, not verified: '.implode(', ', $lodging).'.' : '')]);
        }
        DB::table('itinerary_days')->where('id', $dayId)->update(['estimated_cost' => $this->money($cost)]);

        return $cost;
    }

    /** A leg as its timed parts. A leg without stops is one ride. */
    private function pieces(array $leg, array $event): array
    {
        $at = $event['start'];
        $pieces = [];
        foreach ($leg['stops'] ?? [['kind' => 'ride', 'seconds' => $event['end'] - $event['start'], 'meters' => $leg['meters']]] as $piece) {
            $pieces[] = ['start' => $at, 'end' => $at + $piece['seconds'], 'from' => $event['from'], 'to' => $event['to']] + $piece;
            $at += $piece['seconds'];
        }

        return $pieces;
    }

    private function hubTitle(array $piece): string
    {
        return 'Change at '.$piece['label'];
    }

    private function mealTitle(int $at, DateTimeZone $zone): string
    {
        $time = (new DateTimeImmutable('@'.$at))->setTimezone($zone)->format('H:i');

        return match (true) {
            $time < '10:30' => 'Breakfast',
            $time < '15:30' => 'Lunch',
            $time < '18:00' => 'Tea break',
            default => 'Dinner',
        };
    }

    private function mealNotes(array $day, array $event, array $input): ?string
    {
        $food = $event['location'] === $day['destination'] ? ($input['surroundings'][$day['destination']]['food'] ?? []) : [];

        return $food ? 'Mapped places to eat nearby, not verified: '.implode(', ', $food).'.' : null;
    }

    private function stop(int $day, int $order, string $type, string $title, int $start, int $end, array $extra = []): int
    {
        return DB::table('itinerary_stops')->insertGetId($extra + [
            'itinerary_day_id' => $day, 'stop_order' => $order, 'stop_type' => $type,
            'title_override' => mb_substr($title, 0, 180),
            'planned_arrival' => gmdate('Y-m-d H:i:s', $start), 'planned_departure' => gmdate('Y-m-d H:i:s', $end),
            'visit_duration_minutes' => intdiv($end - $start, 60), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function leg(int $version, int $day, string $date, int $from, int $to, array $event, array $proposal, array $rates, array $input): int
    {
        $matrix = $proposal['matrix'];
        $leg = $matrix->leg($event['from'], $event['to'], $date);
        $officialId = $leg['official_route_fare_id'] ?? null;
        $priced = empty($leg['unpriced']);
        // A listed fare whose date nobody has checked is shown as published, not official.
        $listed = $officialId !== null && ! empty($leg['is_estimate']);
        $rate = $officialId === null ? ($rates[$leg['rate_id'] ?? ''] ?? null) : [
            'basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'is_estimate' => $listed,
            'source' => $leg['source_url'].' ('.$leg['fare_category'].'; route fare #'.$officialId.')',
        ];
        $ruleType = $priced ? ($officialId === null ? 'transport_rate' : 'official_bus_route') : null;
        $ruleId = $officialId ?? $leg['rate_id'];
        $evidenceType = ! $priced ? null : ($officialId !== null ? ($listed ? 'published' : 'official') : (($rate['is_estimate'] ?? false) ? 'estimated' : 'published'));
        $a = $proposal['points'][$event['from']];
        $b = $proposal['points'][$event['to']];
        $category = $a['destination'] !== null && $b['destination'] !== null && $a['destination'] !== $b['destination']
            ? 'intercity_transport' : 'local_transport';
        $local = ($event['kind'] ?? 'ride') === 'local';
        $first = $event['first'] ?? true;
        // Roads and walking paths are both provider routes.
        $estimated = ! in_array($matrix->source['distance_type'], ['road', 'path'], true) || ! empty($leg['estimated']);
        $minutes = round($event['seconds'] / 60, 2);
        $distance = round($event['meters'] / 1000, 3);
        if (! $first && $priced) {
            // One fare covers the whole journey and is counted on its first part.
            $leg = ['cost_minor' => 0, 'included' => true] + $leg;
        }
        DB::table('itinerary_route_segments')->insert([
            'itinerary_version_id' => $version, 'from_stop_id' => $from, 'to_stop_id' => $to,
            'segment_type' => $input['mode']['code'] === 'walking' ? 'urban_walk' : 'road_vehicle',
            'route_status' => $estimated ? 'estimated' : 'available', 'duration_minutes' => $minutes,
            'distance_km' => $distance, 'estimated_cost' => $priced ? $this->money($leg['cost_minor']) : null,
            'routing_provider' => $estimated ? 'distance_estimate' : $matrix->source['provider'],
            'routing_profile' => $local ? 'local-transfer' : $matrix->source['profile'],
            'pricing_basis' => $rate['basis'] ?? null,
            'notes' => implode(' ', array_filter([
                $local ? 'Local jeep, bus or taxi. The time is an estimate, not a timetable.' : null,
                ! $estimated ? null : ($matrix->source['assumption'] ?? 'No usable road route was available. Distance and time are estimates.'),
                empty($leg['included']) ? null : ($first ? 'The fare is counted on the first day of this journey.' : 'The fare is counted on the first part of this journey.')])) ?: null,
            'pricing_rule_type' => $ruleType, 'pricing_rule_id' => $ruleId, 'price_evidence_type' => $evidenceType,
            'retrieved_at' => gmdate('Y-m-d H:i:s', strtotime($matrix->source['retrieved_at'])),
        ]);
        DB::table('itinerary_stops')->where('id', $to)->update([
            'travel_from_previous_minutes' => $minutes, 'travel_distance_from_previous_km' => $distance,
            'transport_mode_id' => DB::table('transport_modes')->where('id', $input['mode']['id'])->value('id'),
        ]);
        if (! $priced || ! empty($leg['included'])) {
            return $leg['cost_minor'];
        }
        $quantity = $rate['basis'] === 'per_person' ? $input['travelers'] : 1;
        $kind = $officialId !== null ? ($listed ? 'Listed ' : 'Official ').$leg['fare_category'].' bus fare: '
            : (($rate['cost_kind'] ?? 'passenger_fare') === 'operating' ? 'Operating cost estimate: ' : 'Transport estimate: ');
        $this->estimate($version, $day, $category, $kind.$a['label'].' → '.$b['label'], $quantity, $leg['cost_minor'], $input['currency'], $rate['source'],
            ($rate['is_estimate'] ?? false) || $rate['basis'] === 'per_vehicle',
            ['type' => $ruleType, 'id' => $ruleId, 'evidence' => $evidenceType]);

        return $leg['cost_minor'];
    }

    private function estimate(int $version, int $day, string $category, string $label, int $quantity, int $minor, string $currency, string $source, bool $assumed = false, ?array $pricing = null): void
    {
        DB::table('expense_estimates')->insert([
            'itinerary_version_id' => $version, 'itinerary_day_id' => $day, 'category' => $category,
            'description' => mb_substr($label, 0, 255), 'quantity' => $quantity,
            'unit_cost' => $this->money(intdiv($minor, $quantity)), 'total_cost' => $this->money($minor),
            'currency' => $currency, 'estimate_source' => mb_substr($source, 0, 180), 'is_assumption' => $assumed,
            'pricing_rule_type' => $pricing['type'] ?? null, 'pricing_rule_id' => $pricing['id'] ?? null,
            'price_evidence_type' => $pricing['evidence'] ?? null,
        ]);
    }

    private function money(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }
}
