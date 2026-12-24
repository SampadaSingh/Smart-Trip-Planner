<?php

namespace App\Services\Planning;

use App\Algorithms\PreferenceScorer;

/**
 * Orders attractions for one trip. Must-visit places come first, then places the traveller picked, then places
 * matching their interests; popular places and places seen in published itineraries only fill what is left.
 * Within a group the order alternates between the selected interests.
 */
final class AttractionRanker
{
    private const MUST = 3;

    private const CHOSEN = 2;

    private const MATCHED = 1;

    /**
     * @param  array<string, array>  $places  Captured attractions; those with issues are ignored.
     * @param  array  $input  Uses interests, budget_minor, environment, history and package_evidence.
     * @return array{status: string, ranked: list<array>} Best first, each with tier, score and utility.
     */
    public function rank(array $places, array $input): array
    {
        $candidates = [];
        foreach ($places as $id => $place) {
            if (! $place['issues']) {
                $candidates[$id] = ['interests' => $place['interests'], 'factors' => $this->factors($id, $place, $input)];
            }
        }
        if ($candidates === []) {
            return ['status' => 'ranked', 'ranked' => []];
        }
        $scorer = new PreferenceScorer(maxCandidates: count($candidates));
        $result = $scorer->rank($candidates, $input['interests'] ?? [], config('planner.scoring'));
        $visited = array_flip($input['history']['visited'] ?? []);
        $tiers = [];
        foreach ($result['ranked'] as $row) {
            $place = $places[$row['id']];
            $tier = match (true) {
                $place['priority'] === 'must_visit' => self::MUST,
                (bool) ($place['chosen'] ?? false) => self::CHOSEN,
                $row['matched_interests'] !== [] && ! isset($visited[$place['id']]) => self::MATCHED,
                default => 0,
            };
            $row['score'] ??= 0.0;
            $tiers[$tier][$row['id']] = $row + ['tier' => $tier, 'utility' => max(1, $tier * 1000 + (int) round(1000 * $row['score']))];
        }
        krsort($tiers);
        $covered = [];
        $ranked = [];
        foreach ($tiers as $rows) {
            array_push($ranked, ...$this->spread($rows, $places, $covered));
        }

        return ['ranked' => $ranked] + $result;
    }

    /** A short explanation shown to the traveller. It names facts used in the ranking, never package text. */
    public function reason(array $place, array $row, array $input): string
    {
        $parts = [];
        if ($place['priority'] === 'must_visit') {
            $parts[] = 'Must-visit: you asked for this place';
        } elseif ($place['chosen'] ?? false) {
            $parts[] = 'You selected this place';
        }
        $matched = $row['matched_interests'] ?? [];
        arsort($matched);
        $names = array_filter(array_map(fn ($tag) => $input['interest_labels'][$tag] ?? null, array_slice(array_keys($matched), 0, 3)));
        if ($names) {
            $parts[] = 'Matches: '.implode(', ', $names);
        }
        if (($input['package_evidence']['places'][$place['id']] ?? 0) > 0) {
            $parts[] = 'Recommended from similar itineraries';
        }

        return $parts ? implode(' · ', $parts)
            : 'Fills free time in '.($input['destinations'][$place['destination']]['label'] ?? 'your destination');
    }

    private function factors(string $id, array $place, array $input): array
    {
        $factors = [
            'priority' => $place['priority'] === 'must_visit' ? 1 : (($place['chosen'] ?? false) ? 0.75 : 0.5),
            'quality' => $place['quality'] === null ? null : min(1.0, max(0.0, (float) $place['quality'] / 100)),
            'budget' => 1 - min(1, $place['cost_minor'] / max(1, $input['budget_minor'])),
        ];
        $environment = $input['environment'] ?? null;
        if (in_array($environment, ['indoor', 'outdoor'], true) && in_array($place['environment'], ['indoor', 'outdoor', 'mixed'], true)) {
            $factors['environment'] = $environment === $place['environment'] ? 1 : ($place['environment'] === 'mixed' ? 0.5 : 0);
        }
        $history = $input['history'] ?? [];
        if (in_array($place['id'], $history['visited'] ?? [], true)) {
            $factors['history'] = 0;
        } elseif ($taste = $history['interests'] ?? []) {
            $factors['history'] = $this->similarity($taste, $place['interests']);
        }
        if ($evidence = $input['package_evidence']['places'] ?? []) {
            $factors['evidence'] = min(1.0, (float) ($evidence[$place['id']] ?? 0));
        }

        return $factors;
    }

    /** Greedy order that holds a place back while another interest has had fewer places in the same destination. */
    private function spread(array $rows, array $places, array &$covered): array
    {
        $strength = (float) config('planner.interest_spread');
        $ordered = [];
        while ($rows) {
            $best = null;
            $bestValue = -1.0;
            foreach ($rows as $id => $row) {
                $counts = array_map(fn ($tag) => $covered[$places[$id]['destination']][$tag] ?? 0, array_keys($row['matched_interests']));
                $value = $row['score'] / (1 + $strength * ($counts ? min($counts) : 0));
                if ($value > $bestValue) {
                    [$best, $bestValue] = [$id, $value];
                }
            }
            foreach (array_keys($rows[$best]['matched_interests']) as $tag) {
                $region = $places[$best]['destination'];
                $covered[$region][$tag] = ($covered[$region][$tag] ?? 0) + 1;
            }
            $ordered[] = $rows[$best];
            unset($rows[$best]);
        }

        return $ordered;
    }

    private function similarity(array $left, array $right): float
    {
        $dot = $a = $b = 0.0;
        foreach ($left as $tag => $weight) {
            $dot += $weight * ($right[$tag] ?? 0);
            $a += $weight ** 2;
        }
        foreach ($right as $weight) {
            $b += $weight ** 2;
        }

        return $a > 0 && $b > 0 ? min(1.0, $dot / sqrt($a * $b)) : 0.0;
    }
}
