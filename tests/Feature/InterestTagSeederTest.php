<?php

namespace Tests\Feature;

use App\Models\InterestTag;
use App\Models\User;
use Database\Seeders\InterestTagSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterestTagSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_interests_are_offered_in_the_profile_and_trip_form_without_duplicates(): void
    {
        InterestTag::create(['name' => 'Renamed by admin', 'slug' => 'photography', 'is_active' => true]);
        $this->seed(InterestTagSeeder::class);
        $this->seed(InterestTagSeeder::class);

        $this->assertSame(15, InterestTag::count());
        $this->assertDatabaseHas('interest_tags', ['slug' => 'photography', 'name' => 'Renamed by admin']);

        $this->actingAs(User::factory()->create());
        foreach (['traveler.profile', 'traveler.trips.create'] as $page) {
            $response = $this->get(route($page))->assertOk();
            foreach (array_diff_key(InterestTagSeeder::INTERESTS, ['photography' => '']) as $name) {
                $response->assertSee($name);
            }
        }
    }
}
