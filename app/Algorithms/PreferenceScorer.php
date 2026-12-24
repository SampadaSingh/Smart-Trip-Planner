<?php

declare(strict_types=1);

namespace App\Algorithms;

use InvalidArgumentException;

final class PreferenceScorer
{
    public const REVISION = 'weighted-cosine-v2';

    public const DEFAULT_WEIGHTS = [
        'interest' => 0.30,
        'priority' => 0.15,
        'quality' => 0.15,
        'budget' => 0.15,
        'convenience' => 0.10,
        'pace' => 0.10,
        'environment' => 0.05,
        // Disabled by default; the itinerary planner sets their weights in config/planner.php.
        'history' => 0,
        'evidence' => 0,
    ];

    public function __construct(private readonly int $maxCandidates = 60, private readonly int $maxTags = 256)
    {
        if ($maxCandidates < 1 || $maxTags < 1) {
            throw new InvalidArgumentException('Scoring limits must be positive.');
        }
    }

    /**
     * @param  array<string, array{interests?: ?array, factors?: array, missing?: array}>  $candidates  Eligible candidates only.
     * @param  array<string, int|float>  $interests  Sparse tag-weight vector.
     * @param  ?array<string, int|float>  $weights  Complete custom weight profile; omitted factors get zero weight.
     */
    public function rank(array $candidates, array $interests, ?array $weights = null): array
    {
        if (count($candidates) > $this->maxCandidates) {
            return ['status' => 'resource_limit', 'reason' => 'candidate_limit', 'ranked' => [], 'revision' => self::REVISION];
        }
        $weights ??= self::DEFAULT_WEIGHTS;
        $this->validateFactors($weights, array_keys(self::DEFAULT_WEIGHTS));
        $weights = array_replace(array_fill_keys(array_keys(self::DEFAULT_WEIGHTS), 0), $weights);
        $scaled = $this->scaled($weights);
        if (! $scaled) {
            throw new InvalidArgumentException('At least one factor weight must be positive.');
        }
        $total = array_sum($scaled);
        $weights = array_map(fn ($weight) => $weight / $total, $scaled);
        $profile = $this->unitVector($interests);
        $ranked = [];

        foreach ($candidates as $id => $candidate) {
            if ((string) $id === '') {
                throw new InvalidArgumentException('Candidate IDs must be nonempty.');
            }
            $factors = $candidate['factors'] ?? [];
            $this->validateFactors($factors, array_diff(array_keys($weights), ['interest']));
            $matched = [];
            $interestReason = null;
            if ($weights['interest'] > 0) {
                $vector = $candidate['interests'] ?? null;
                [$similarity, $matched, $interestReason] = $this->interest($profile, $vector);
                $factors['interest'] = $similarity;
            }
            $coverage = 0.0;
            $missing = [];
            $available = [];
            foreach ($weights as $name => $weight) {
                if ($weight === 0.0) {
                    continue;
                }
                $value = $factors[$name] ?? null;
                if ($value === null) {
                    $missing[$name] = $name === 'interest'
                        ? $interestReason
                        : ($candidate['missing'][$name] ?? 'factor_unavailable');

                    continue;
                }
                if (! (is_int($value) || is_float($value)) || ! is_finite($value) || $value < 0 || $value > 1) {
                    throw new InvalidArgumentException("Factor {$name} must be in [0, 1].");
                }
                $coverage += $weight;
                $available[$name] = $value;
            }
            $contributions = [];
            foreach ($available as $name => $value) {
                $effectiveWeight = $weights[$name] / $coverage;
                $contributions[$name] = ['value' => $value, 'weight' => $effectiveWeight, 'contribution' => $effectiveWeight * $value];
            }
            $ranked[] = [
                'id' => (string) $id,
                'score' => $available ? min(1.0, array_sum(array_column($contributions, 'contribution'))) : null,
                'coverage' => min(1.0, $coverage),
                'factors' => $contributions,
                'missing' => $missing,
                'interest_reason' => $interestReason,
                'matched_interests' => $matched,
            ];
        }
        usort($ranked, fn ($left, $right) => ($right['score'] ?? -1) <=> ($left['score'] ?? -1) ?: strcmp($left['id'], $right['id']));

        return ['status' => 'ranked', 'revision' => self::REVISION, 'weights' => $weights, 'ranked' => $ranked];
    }

    private function interest(array $profile, ?array $vector): array
    {
        $candidate = $vector === null ? null : $this->unitVector($vector);
        if (! $profile) {
            return [null, [], 'zero_user_vector'];
        }
        if ($candidate === null) {
            return [null, [], 'interest_tags_unavailable'];
        }
        if (! $candidate) {
            return [0.0, [], 'zero_candidate_vector'];
        }
        $matched = [];
        foreach (array_intersect_key($profile, $candidate) as $tag => $weight) {
            if ($weight > 0 && $candidate[$tag] > 0) {
                $matched[$tag] = $weight * $candidate[$tag];
            }
        }

        return [min(1.0, (float) array_sum($matched)), $matched, null];
    }

    private function unitVector(array $vector): array
    {
        if (count($vector) > $this->maxTags || array_key_exists('', $vector)) {
            throw new InvalidArgumentException('Invalid tag vocabulary or tag limit exceeded.');
        }
        ksort($vector, SORT_STRING);
        $scaled = $this->scaled($vector);
        $norm = sqrt(array_sum(array_map(fn ($value) => $value ** 2, $scaled)));

        return $scaled ? array_map(fn ($value) => $value / $norm, $scaled) : [];
    }

    private function scaled(array $values): array
    {
        foreach ($values as $value) {
            if (! (is_int($value) || is_float($value)) || ! is_finite($value) || $value < 0) {
                throw new InvalidArgumentException('Weights must be finite, nonnegative numbers.');
            }
        }
        $max = $values ? max($values) : 0;

        return $max > 0 ? array_map(fn ($value) => (float) ($value / $max), $values) : [];
    }

    private function validateFactors(array $values, array $names): void
    {
        if (array_diff(array_keys($values), $names)) {
            throw new InvalidArgumentException('Unrecognized scoring factor.');
        }
    }
}
