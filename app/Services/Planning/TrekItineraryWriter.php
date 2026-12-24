<?php

namespace App\Services\Planning;

use App\Models\GenerationRun;
use App\Models\TrekkingStage;
use Illuminate\Support\Facades\DB;

/** Saves a trek plan from TrekPlanner as an itinerary version with trek-stage days, stops and path segments. */
final class TrekItineraryWriter
{
    /** The caller holds the parent trip and run locks in a single transaction. */
    public function persist(GenerationRun $run, array $proposal): int
    {
        $input = $run->input_snapshot;
        $stages = TrekkingStage::whereIn('id', array_column($input['stages'], 'id'))->get()->keyBy('id');
        $snapshot = array_column($input['stages'], null, 'id');
        $number = 1 + (int) DB::table('itinerary_versions')->where('trip_id', $run->trip_id)->max('version_number');
        $travelSeconds = 0;
        foreach ($proposal['timeline'] as $events) {
            foreach ($events as $event) {
                $travelSeconds += $event['type'] === 'stage' ? $event['end'] - $event['start'] : 0;
            }
        }
        $version = DB::table('itinerary_versions')->insertGetId([
            'trip_id' => $run->trip_id, 'version_number' => $number,
            'version_reason' => $number === 1 ? 'initial' : 'regenerated', 'status' => 'draft',
            'total_estimated_cost' => '0.00', 'currency' => $input['currency'],
            'total_travel_minutes' => (int) ceil($travelSeconds / 60),
            'total_distance_km' => round($proposal['validation']['mapped_meters'] / 1000, 2),
            'created_by_user_id' => $run->requested_by_user_id,
            'feasibility_summary' => 'Trek plan for '.$input['route']['name'].' built from typical published stages (unverified). Costs are not estimated.',
            'algorithm_summary_json' => json_encode([
                'kind' => 'trek', 'generation_run_id' => $run->id, 'input_revision' => $run->input_revision,
                'algorithm_version' => $run->algorithm_version, 'provider' => 'trek_stages', 'route' => $input['route'],
                'package' => $input['package'] ?? null, 'travelers' => $input['travelers'],
                'points' => $proposal['points'], 'days' => $proposal['days'], 'timeline' => $proposal['timeline'],
                'validation' => $proposal['validation'],
            ], JSON_THROW_ON_ERROR),
        ]);

        $dayNumber = 0;
        foreach ($proposal['timeline'] as $date => $events) {
            $day = $proposal['days'][$date];
            $dayId = DB::table('itinerary_days')->insertGetId([
                'itinerary_version_id' => $version, 'day_number' => ++$dayNumber, 'itinerary_date' => $date,
                'day_type' => $day['route_day'] !== null && collect($events)->contains('type', 'stage') ? 'trek_stage' : 'rest',
                'title' => mb_substr($day['title'], 0, 180), 'start_time' => $day['start'], 'end_time' => $day['end'],
                'estimated_cost' => '0.00',
                'notes' => mb_substr(implode(' · ', array_filter([
                    $day['overnight_altitude_m'] ? 'Overnight '.$day['overnight'].' · '.number_format($day['overnight_altitude_m']).' m' : null,
                    ($day['accommodation'] ?? null) ? 'Lodging: '.$day['accommodation'] : null,
                    ($day['meals'] ?? null) ? 'Meals: '.$day['meals'] : null,
                ])), 0, 2000) ?: null,
            ]);
            $order = 0;
            $previous = null;
            foreach ($events as $event) {
                if ($event['type'] === 'rest') {
                    $this->stop($dayId, ++$order, 'rest', $event['label'], $event['start'], $event['end'], ['trekking_stage_id' => $event['stage'] ?? null]);

                    continue;
                }
                if ($event['type'] === 'start') {
                    $previous = $this->stop($dayId, ++$order, 'trek_stage', $event['label'], $event['start'], $event['end']);

                    continue;
                }
                $stage = $stages->get($event['stage']);
                $data = $snapshot[$event['stage']];
                $last = $event === end($events);
                $stopId = $this->stop($dayId, ++$order, $last && $data['overnight_altitude_m'] ? 'overnight' : ($data['mode'] === 'walk' ? 'trek_stage' : 'transport'),
                    $event['to'], $event['end'], $event['end'], [
                        'trekking_stage_id' => $stage?->id,
                        'notes' => mb_substr(trim(implode(' ', array_filter([
                            $data['note'],
                            $data['max_altitude_m'] ? 'Highest point about '.number_format($data['max_altitude_m']).' m.' : null,
                            $last && $data['overnight_altitude_m'] ? 'Overnight at about '.number_format($data['overnight_altitude_m']).' m.' : null,
                        ]))), 0, 2000) ?: null,
                        'travel_from_previous_minutes' => round(($event['end'] - $event['start']) / 60, 2),
                        'travel_distance_from_previous_km' => $data['distance_km'],
                    ]);
                $this->segment($version, $previous, $stopId, $event, $data, $stage);
                $previous = $stopId;
            }
        }

        return $version;
    }

    private function segment(int $version, int $from, int $to, array $event, array $data, ?TrekkingStage $stage): void
    {
        $mapped = in_array($data['geometry_source'], ['walking_router', 'road_router'], true) && $stage?->geometry_json;
        $line = $stage?->lineCoordinates() ?? [[$data['from_point'][1], $data['from_point'][0]], [$data['to_point'][1], $data['to_point'][0]]];
        DB::table('itinerary_route_segments')->insert([
            'itinerary_version_id' => $version, 'from_stop_id' => $from, 'to_stop_id' => $to,
            'segment_type' => $data['mode'] === 'walk' ? 'trek_stage' : 'trek_access',
            'distance_km' => $data['distance_km'], 'duration_minutes' => round(($event['end'] - $event['start']) / 60, 2),
            'estimated_cost' => null,
            'geometry_json' => json_encode(['type' => 'LineString', 'coordinates' => $line], JSON_THROW_ON_ERROR),
            'routing_provider' => $mapped ? ($data['geometry_source'] === 'walking_router' ? 'osrm_foot' : 'osrm') : 'straight_line',
            'routing_profile' => match ($data['mode']) {
                'walk' => 'foot', 'jeep' => 'driving', default => $data['mode']
            },
            'route_status' => $mapped ? 'available' : 'estimated',
            'notes' => $mapped ? null : ($data['mode'] === 'flight' ? 'Flight; line shows direction only.' : 'No mapped path was found; the line is a straight-line estimate. Time is the typical published stage time.'),
        ]);
    }

    private function stop(int $day, int $order, string $type, string $title, int $start, int $end, array $extra = []): int
    {
        return DB::table('itinerary_stops')->insertGetId($extra + [
            'itinerary_day_id' => $day, 'stop_order' => $order, 'stop_type' => $type,
            'title_override' => mb_substr($title, 0, 180),
            'planned_arrival' => gmdate('Y-m-d H:i:s', $start), 'planned_departure' => gmdate('Y-m-d H:i:s', $end),
            'visit_duration_minutes' => intdiv($end - $start, 60), 'is_optional' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
