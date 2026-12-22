<?php

namespace App\Services\Planning;

use App\Models\Attraction;
use App\Models\TravelPackage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Turns published packages into ranking evidence for the itinerary planner: which catalog places appear in
 * similar itineraries, their usual order, and where such trips stay overnight. Only names are matched. No package
 * text, times or day plans are returned, and the planner validates every place itself.
 */
final class PackageItineraryEvidence
{
    private const LODGING = ['homestay' => 'Homestay', 'guesthouse' => 'Guesthouse', 'resort' => 'Resort', 'lodge' => 'Lodge', 'hotel' => 'Hotel'];

    /**
     * @param  array<string, array{label: string}>  $destinations
     * @param  list<int>  $chosenIds  Places the traveller picked; places seen alongside them score higher.
     * @return array{places: array<int, float>, order: array<int, float>, stays: array<string, array>}
     */
    public function forTrip(array $destinations, int $days, array $candidateIds, array $chosenIds = []): array
    {
        $empty = ['places' => [], 'order' => [], 'stays' => []];
        if (! config('planner.evidence.enabled')) {
            return $empty;
        }
        $wanted = array_flip($candidateIds);
        $chosen = array_flip($chosenIds);
        $score = $order = $weights = $stays = [];
        foreach ($this->index() as $package) {
            $similar = 1 / (1 + abs($package['days'] - $days) / max(1, $days));
            $places = array_intersect_key($package['places'], $wanted);
            $together = array_intersect_key($places, $chosen) ? 1.5 : 1.0;
            foreach ($places as $id => $position) {
                $score[$id] = ($score[$id] ?? 0) + $similar * $together;
                $order[$id] = ($order[$id] ?? 0) + $similar * $position;
                $weights[$id] = ($weights[$id] ?? 0) + $similar;
            }
            foreach ($destinations as $key => $destination) {
                $name = trim($this->normalize($destination['label']));
                foreach ($package['stays'] as [$place, $kind]) {
                    if ($name !== '' && str_contains(' '.$place.' ', ' '.$name.' ')) {
                        $stays[$key][$kind] = ($stays[$key][$kind] ?? 0) + 1;
                    }
                }
            }
        }
        if ($score) {
            $max = max($score);
            $score = array_map(fn ($value) => round($value / $max, 4), $score);
            ksort($score);
            foreach ($order as $id => $total) {
                $order[$id] = round($total / $weights[$id], 4);
            }
            ksort($order);
        }
        foreach ($stays as $key => $kinds) {
            arsort($kinds);
            $stays[$key] = ['area' => $destinations[$key]['label'], 'kind' => array_key_first($kinds), 'itineraries' => array_sum($kinds)];
        }

        return ['places' => $score, 'order' => $order, 'stays' => $stays];
    }

    /** @return list<array{days: int, places: array<int, float>, stays: list<array{string, string}>}> */
    private function index(): array
    {
        $version = sha1(json_encode([TravelPackage::visible()->count(), TravelPackage::max('updated_at'), Attraction::count(), Attraction::max('updated_at')]));

        return Cache::remember('planner.package-evidence.'.$version, now()->addMinutes((int) config('planner.evidence.cache_minutes')), fn () => $this->build());
    }

    private function build(): array
    {
        $names = [];
        foreach (Attraction::where('is_active', true)->whereNull('merged_into_attraction_id')->orderBy('id')->get(['id', 'name']) as $place) {
            $name = $this->normalize($place->name);
            if (strlen(trim($name)) >= 4) {
                $names[$place->id] = $name;
            }
        }
        $index = [];
        foreach (TravelPackage::visible()->with('days:id,travel_package_id,source_order,title,route_text,description,to_name,accommodation')->orderBy('id')->get(['id', 'duration_days']) as $package) {
            $places = $stays = [];
            $total = max(1, $package->days->count());
            foreach ($package->days->sortBy('source_order')->values() as $position => $day) {
                $text = $this->normalize($day->title.' '.$day->route_text.' '.$day->description);
                foreach ($names as $id => $name) {
                    $at = isset($places[$id]) ? false : strpos($text, $name);
                    if ($at !== false) {
                        // Day first, then the position of the name within that day.
                        $places[$id] = round(($position + $at / max(1, strlen($text))) / $total, 4);
                    }
                }
                $lodging = trim($this->normalize($day->accommodation));
                foreach (self::LODGING as $word => $label) {
                    if (str_contains($lodging, $word)) {
                        $stays[] = [trim($this->normalize($day->to_name)), $label];
                        break;
                    }
                }
            }
            if ($places || $stays) {
                $index[] = ['days' => (int) ($package->duration_days ?: $total), 'places' => $places, 'stays' => array_values(array_unique($stays, SORT_REGULAR))];
            }
        }

        return $index;
    }

    private function normalize(?string $text): string
    {
        return ' '.trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(Str::ascii((string) $text)))).' ';
    }
}
