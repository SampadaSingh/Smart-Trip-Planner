<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TripPlanningFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_trip_starts_with_local_planning_defaults_and_unresolved_endpoints(): void
    {
        $user = User::factory()->create();

        $trip = $user->trips()->create([
            'title' => 'Kathmandu draft',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'input_revision' => 50,
        ])->refresh();

        $this->assertSame('Asia/Kathmandu', $trip->timezone);
        $this->assertSame('open', $trip->route_type);
        $this->assertSame(1, $trip->input_revision);
        $this->assertNull($trip->start_latitude);
        $this->assertNull($trip->start_longitude);
        $this->assertNull($trip->end_latitude);
        $this->assertNull($trip->end_longitude);
        $this->assertSame($user->id, $trip->user_id);
    }

    public function test_a_trip_preserves_endpoint_precision_labels_and_an_explicit_timezone(): void
    {
        $user = User::factory()->create();

        $trip = $user->trips()->create([
            'title' => 'Pinned endpoints',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'timezone' => 'Asia/Kathmandu',
            'route_type' => 'return_to_start',
            'start_location_text' => 'My starting point',
            'end_location_text' => 'My return point',
            'start_latitude' => '27.7172453',
            'start_longitude' => '85.3239605',
            'end_latitude' => '-90.0000000',
            'end_longitude' => '180.0000000',
        ])->refresh();

        $this->assertSame('27.7172453', $trip->start_latitude);
        $this->assertSame('85.3239605', $trip->start_longitude);
        $this->assertSame('-90.0000000', $trip->end_latitude);
        $this->assertSame('180.0000000', $trip->end_longitude);
        $this->assertSame('My starting point', $trip->start_location_text);
        $this->assertSame('My return point', $trip->end_location_text);
        $this->assertSame('return_to_start', $trip->route_type);
        $this->assertSame('2026-12-10', $trip->start_date->toDateString());
    }
}
