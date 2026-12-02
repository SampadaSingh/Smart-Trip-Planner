<?php

namespace Tests\Unit;

use App\Algorithms\PreferenceScorer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PreferenceScorerTest extends TestCase
{
    public function test_known_cosine_and_weighted_contributions_with_missing_evidence(): void
    {
        $result = (new PreferenceScorer)->rank([
            'matched' => ['interests' => ['heritage' => 1], 'missing' => ['quality' => 'unreviewed']],
            'mixed' => ['interests' => ['hike' => 1], 'factors' => ['quality' => 0.5]],
            'orthogonal' => ['interests' => ['food' => 1]],
            'unscored' => [],
        ], ['heritage' => 3, 'hike' => 4], ['interest' => 3, 'quality' => 1]);

        $this->assertSame(['mixed', 'matched', 'orthogonal', 'unscored'], array_column($result['ranked'], 'id'));
        [$mixed, $matched, $orthogonal, $unscored] = $result['ranked'];
        $this->assertEqualsWithDelta(0.725, $mixed['score'], 1e-12);
        $this->assertEqualsWithDelta(0.60, $mixed['factors']['interest']['contribution'], 1e-12);
        $this->assertSame(0.125, $mixed['factors']['quality']['contribution']);
        $this->assertEqualsWithDelta(0.60, $matched['matched_interests']['heritage'], 1e-12);
        $this->assertSame(0.75, $matched['coverage']);
        $this->assertSame(['quality' => 'unreviewed'], $matched['missing']);
        $this->assertSame(0.0, $orthogonal['score']);
        $this->assertNull($unscored['score']);
    }

    public function test_zero_profile_omits_interest_and_ties_are_stable(): void
    {
        $scorer = new PreferenceScorer;
        $places = ['2' => ['interests' => ['art' => 1], 'factors' => ['priority' => 1]],
            '10' => ['interests' => ['art' => 0], 'factors' => ['priority' => 1]]];

        $result = $scorer->rank($places, ['art' => 0], ['interest' => 1, 'priority' => 1]);

        $this->assertSame(['10', '2'], array_column($result['ranked'], 'id'));
        $this->assertSame(1.0, $result['ranked'][0]['score']);
        $this->assertSame(['interest' => 'zero_user_vector'], $result['ranked'][0]['missing']);
        $this->assertSame($result, $scorer->rank(array_reverse($places, true), [], ['priority' => 1, 'interest' => 1]));
        $withInterest = $scorer->rank($places, ['art' => PHP_FLOAT_MAX], ['interest' => 1]);
        $this->assertSame(['2', '10'], array_column($withInterest['ranked'], 'id'));
        $this->assertSame(0.0, $withInterest['ranked'][1]['score']);
        $this->assertSame('zero_candidate_vector', $withInterest['ranked'][1]['interest_reason']);
    }

    public function test_rejects_all_zero_custom_weights(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PreferenceScorer)->rank([], [], ['interest' => 0]);
    }

    public function test_rejects_nonfinite_vectors_and_caps_candidate_count(): void
    {
        $result = (new PreferenceScorer(maxCandidates: 1))->rank(['a' => [], 'b' => []], []);
        $this->assertSame('resource_limit', $result['status']);
        $this->expectException(InvalidArgumentException::class);

        (new PreferenceScorer)->rank(['a' => ['interests' => ['art' => INF]]], ['art' => 1]);
    }
}
