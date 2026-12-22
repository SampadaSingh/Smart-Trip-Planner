<?php

namespace App\Services\Planning;

use App\Models\GenerationRun;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ItineraryProposalWriter
{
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
        foreach ($proposal['timeline'] as $date => $events) {
            foreach ($events as $event) {
                if ($event['type'] === 'travel') {
                    $meters += $matrix->leg($event['from'], $event['to'], $date)['meters'];
                    $seconds += $event['end'] - $event['start'];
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
                'matrix' => $proposal['matrix_evidence'], 'points' => $proposal['points'],
                'days' => $proposal['days'], 'timeline' => $proposal['timeline'],
                'validation' => $proposal['validation'], 'locks' => $proposal['locks'] ?? [],
                'visit_durations' => $proposal['visit_durations'] ?? [],
                'stop_reasons' => $proposal['stop_reasons'] ?? [], 'stays' => $proposal['stays'] ?? [],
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
        foreach ($events as $event) {
            if ($event['type'] === 'travel') {
                $pending = $event;

                continue;
            }
            if ($event['type'] !== 'visit') {
                $this->stop($dayId, ++$order, 'rest', $event['type'] === 'wait' ? 'Wait for opening' : 'Rest break', $event['start'], $event['end']);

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
        DB::table('itinerary_days')->where('id', $dayId)->update(['estimated_cost' => $this->money($cost)]);

        return $cost;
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
        $rate = $officialId === null ? ($rates[$leg['rate_id'] ?? ''] ?? null) : [
            'basis' => 'per_person', 'cost_kind' => 'passenger_fare', 'is_estimate' => false,
            'source' => $leg['source_url'].' ('.$leg['fare_category'].'; DoTM route #'.$officialId.')',
        ];
        $ruleType = $priced ? ($officialId === null ? 'transport_rate' : 'official_bus_route') : null;
        $ruleId = $officialId ?? $leg['rate_id'];
        $evidenceType = ! $priced ? null : ($officialId !== null ? 'official' : (($rate['is_estimate'] ?? false) ? 'estimated' : 'published'));
        $a = $proposal['points'][$event['from']];
        $b = $proposal['points'][$event['to']];
        $category = $a['destination'] !== null && $b['destination'] !== null && $a['destination'] !== $b['destination']
            ? 'intercity_transport' : 'local_transport';
        $minutes = round(($event['end'] - $event['start']) / 60, 2);
        $distance = round($leg['meters'] / 1000, 3);
        DB::table('itinerary_route_segments')->insert([
            'itinerary_version_id' => $version, 'from_stop_id' => $from, 'to_stop_id' => $to,
            'segment_type' => $input['mode']['code'] === 'walking' ? 'urban_walk' : 'road_vehicle',
            'route_status' => $matrix->source['distance_type'] === 'road' ? 'available' : 'estimated', 'duration_minutes' => $minutes,
            'distance_km' => $distance, 'estimated_cost' => $priced ? $this->money($leg['cost_minor']) : null,
            'routing_provider' => $matrix->source['provider'], 'routing_profile' => $matrix->source['profile'],
            'pricing_basis' => $rate['basis'] ?? null,
            'notes' => implode(' ', array_filter([$matrix->source['distance_type'] === 'road' ? null : $matrix->source['assumption'],
                empty($leg['included']) ? null : 'The fare is counted on the first day of this journey.'])) ?: null,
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
        $kind = $officialId !== null ? 'Official '.$leg['fare_category'].' bus fare: '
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
