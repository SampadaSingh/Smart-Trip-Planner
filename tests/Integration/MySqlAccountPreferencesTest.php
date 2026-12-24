<?php

namespace Tests\Integration;

use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class MySqlAccountPreferencesTest extends TestCase
{
    public function test_mysql_preserves_accounts_on_upgrade_and_enforces_preference_integrity(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['127.0.0.1', 'localhost', '::1']);
        $server = new PDO(
            "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4",
            $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->assertStringNotContainsString('MariaDB', $server->getAttribute(PDO::ATTR_SERVER_VERSION));
        $database = 'smart_trip_planner_phase3_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_phase3_test_[a-f0-9]{12}\z/', $database);
        $this->assertNotSame($config['database'], $database);
        $server->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $config['database'] = $database;
        config(['database.connections.phase3_mysql' => $config, 'database.default' => 'phase3_mysql']);
        DB::purge('phase3_mysql');

        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => basename($path) <= '2026_12_01_082203_add_planning_constraints_to_trips_table.php'));
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'phase3_mysql', '--path' => $baseline, '--realpath' => true, '--force' => true]), Artisan::output());
        $user = User::factory()->create();
        $user->preferences()->create(['default_travel_pace' => 'relaxed', 'default_currency' => 'NPR']);
        $before = (array) DB::table('users')->find($user->id);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'phase3_mysql', '--force' => true]), Artisan::output());

        // Later migrations may add columns; every value that was there before must be unchanged.
        $this->assertSame($before, array_intersect_key((array) DB::table('users')->find($user->id), $before));
        $this->assertSame('relaxed', $user->fresh()->preferences->default_travel_pace);
        $tag = InterestTag::create(['name' => 'Heritage', 'slug' => 'heritage']);
        $second = InterestTag::create(['name' => 'Nature', 'slug' => 'nature']);
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving']);

        $this->actingAs($user)->put(route('traveler.profile.update'), [
            'name' => $user->name, 'email' => $user->email, 'preferred_currency' => 'NPR',
            'default_travel_pace' => 'relaxed', 'indoor_outdoor_preference' => 'mixed',
            'default_transport_mode_id' => $mode->id,
            'interests' => [['tag_id' => $tag->id, 'weight' => '0.6250']],
        ])->assertRedirect(route('traveler.profile'))->assertSessionHasNoErrors();

        $this->assertSame('0.6250', $user->fresh()->defaultInterests->first()->pivot->weight);
        $this->assertSame($mode->id, $user->fresh()->preferences->defaultTransportMode->id);
        $this->assertRejected(['user_id' => $user->id, 'tag_id' => $tag->id, 'weight' => '0.5'], 1062);
        $this->assertRejected(['user_id' => $user->id, 'tag_id' => $second->id, 'weight' => '1.01'], 3819);
        $this->assertRejected(['user_id' => $user->id, 'tag_id' => $second->id, 'weight' => '-0.01'], 3819);
        $this->assertRejected(['user_id' => $user->id, 'tag_id' => 999999, 'weight' => '0.5'], 1452);

        try {
            $tag->delete();
            $this->fail('A referenced interest tag was deleted.');
        } catch (QueryException $exception) {
            $this->assertSame(1451, (int) $exception->errorInfo[1]);
        }

        $user->delete();
        $this->assertDatabaseMissing('user_interest_preferences', ['user_id' => $user->id]);
        $this->assertDatabaseHas('interest_tags', ['id' => $tag->id]);
        // Retain the generated fixture schema for inspection; never drop a DB.
    }

    private function assertRejected(array $values, int $driverCode): void
    {
        try {
            DB::table('user_interest_preferences')->insert($values);
            $this->fail('Invalid default-interest data was accepted.');
        } catch (QueryException $exception) {
            $this->assertSame($driverCode, (int) $exception->errorInfo[1]);
        }
    }
}
