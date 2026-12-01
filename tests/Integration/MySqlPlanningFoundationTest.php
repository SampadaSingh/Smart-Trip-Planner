<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MySqlPlanningFoundationTest extends TestCase
{
    private static ?string $database = null;

    private Connection $testConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTrue(app()->environment('testing'));

        if (self::$database === null) {
            self::$database = $this->createIsolatedDatabase();
            $this->connectTo(self::$database);
            $this->migrate();
        } else {
            $this->connectTo(self::$database);
        }

        $this->testConnection = DB::connection();
        $this->testConnection->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->testConnection)) {
            while ($this->testConnection->transactionLevel() > 0) {
                $this->testConnection->rollBack();
            }
        }

        parent::tearDown();
    }

    public function test_default_metadata_and_coordinate_boundaries_are_persisted_on_mysql(): void
    {
        $user = User::factory()->create();

        $trip = $user->trips()->create([
            'title' => 'Boundary coordinates',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
            'start_latitude' => '-90.0000000',
            'start_longitude' => '-180.0000000',
            'end_latitude' => '90.0000000',
            'end_longitude' => '180.0000000',
        ])->refresh();

        $this->assertSame('Asia/Kathmandu', $trip->timezone);
        $this->assertSame('open', $trip->route_type);
        $this->assertSame(1, $trip->input_revision);
        $this->assertSame('-90.0000000', $trip->start_latitude);
        $this->assertSame('180.0000000', $trip->end_longitude);
    }

    #[DataProvider('invalidPlanningValues')]
    public function test_mysql_rejects_invalid_planning_values_without_inserting_a_trip(array $values): void
    {
        $user = User::factory()->create();

        try {
            DB::table('trips')->insert(array_replace([
                'user_id' => $user->id,
                'title' => 'Rejected invalid input',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
            ], $values));
            $this->fail('The database accepted invalid planning values.');
        } catch (QueryException $exception) {
            $this->assertSame(3819, (int) $exception->errorInfo[1]);
        }

        $this->assertDatabaseMissing('trips', ['user_id' => $user->id]);
    }

    public static function invalidPlanningValues(): array
    {
        return [
            'start latitude without longitude' => [['start_latitude' => '27.7']],
            'start longitude without latitude' => [['start_longitude' => '85.3']],
            'end latitude without longitude' => [['end_latitude' => '28.2']],
            'end longitude without latitude' => [['end_longitude' => '83.9']],
            'start latitude above range' => [['start_latitude' => '90.0000001', 'start_longitude' => '0']],
            'start latitude below range' => [['start_latitude' => '-90.0000001', 'start_longitude' => '0']],
            'start longitude above range' => [['start_latitude' => '0', 'start_longitude' => '180.0000001']],
            'end latitude above range' => [['end_latitude' => '90.0000001', 'end_longitude' => '0']],
            'end longitude below range' => [['end_latitude' => '0', 'end_longitude' => '-180.0000001']],
            'reversed trip dates' => [['end_date' => '2026-12-09']],
            'zero input revision' => [['input_revision' => 0]],
        ];
    }

    public function test_mysql_rejects_an_update_that_leaves_half_an_endpoint(): void
    {
        $user = User::factory()->create();
        $trip = $user->trips()->create([
            'title' => 'Unchanged valid endpoint',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'start_latitude' => '27.7172453',
            'start_longitude' => '85.3239605',
        ]);

        try {
            DB::table('trips')->where('id', $trip->id)->update(['start_longitude' => null]);
            $this->fail('The database accepted an incomplete endpoint update.');
        } catch (QueryException $exception) {
            $this->assertSame(3819, (int) $exception->errorInfo[1]);
        }

        $this->assertSame('85.3239605', $trip->refresh()->start_longitude);
    }

    public function test_an_existing_trip_survives_upgrade_and_metadata_only_rollback(): void
    {
        // DDL uses a separate, newly created database, never the application DB
        // or the transactional fixture connection shared by the other tests.
        $this->connectTo($this->createIsolatedDatabase(), 'phase2_upgrade');
        $paths = glob(database_path('migrations/2026_12_01_*planning*trips_table.php'));
        $baseline = array_values(array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => basename($path) < '2026_12_01_082202_add_planning_foundations_to_trips_table.php'));
        $this->migrate($baseline);
        $user = User::factory()->create();
        $tripId = DB::table('trips')->insertGetId([
            'user_id' => $user->id,
            'title' => 'Existing trip preserved',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'budget_amount' => '12345.67',
            'start_location_text' => 'Unresolved original address',
        ]);
        $before = (array) DB::table('trips')->find($tripId);

        $this->migrate();

        $after = (array) DB::table('trips')->find($tripId);
        $this->assertSame($before, array_intersect_key($after, $before));
        $this->assertSame('Asia/Kathmandu', $after['timezone']);
        $this->assertNull($after['start_latitude']);
        $this->assertNull($after['start_longitude']);
        $this->assertSame(1, $after['input_revision']);

        $this->assertSame(0, Artisan::call('migrate:rollback', [
            '--database' => 'phase2_upgrade',
            '--step' => 2,
            '--force' => true,
        ]), Artisan::output());

        $this->assertSame($before, (array) DB::table('trips')->find($tripId));
        $this->assertSame(24, DB::table('migrations')->count());

        $this->migrate();

        $this->assertSame($before, array_intersect_key((array) DB::table('trips')->find($tripId), $before));
        $this->assertSame(26, DB::table('migrations')->count());
    }

    private function createIsolatedDatabase(): string
    {
        $config = config('database.connections.mysql');
        $this->assertEmpty($config['url']);
        $this->assertContains($config['host'], ['127.0.0.1', 'localhost', '::1']);

        $server = new PDO(
            "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4",
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->assertStringNotContainsString('MariaDB', $server->getAttribute(PDO::ATTR_SERVER_VERSION));
        $name = 'smart_trip_planner_phase2_test_'.bin2hex(random_bytes(6));
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_phase2_test_[a-f0-9]{12}\z/', $name);
        $this->assertNotSame($config['database'], $name);
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        // Leave isolated schemas available for inspection; do not DROP a DB.
        return $name;
    }

    private function connectTo(string $database, string $connection = 'phase2_mysql'): void
    {
        $this->assertMatchesRegularExpression('/\Asmart_trip_planner_phase2_test_[a-f0-9]{12}\z/', $database);
        $config = config('database.connections.mysql');
        $config['database'] = $database;
        config(["database.connections.{$connection}" => $config, 'database.default' => $connection]);
        DB::purge($connection);
    }

    private function migrate(?array $paths = null): void
    {
        $arguments = ['--database' => config('database.default'), '--force' => true];

        // Keep the Phase 2 upgrade/rollback fixture pinned to its own baseline
        // as later approved phases add migrations to the same directory.
        $paths ??= array_values(array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => basename($path) <= '2026_12_01_082203_add_planning_constraints_to_trips_table.php'));

        if ($paths !== null) {
            $arguments['--path'] = $paths;
            $arguments['--realpath'] = true;
        }

        $this->assertSame(0, Artisan::call('migrate', $arguments), Artisan::output());
    }
}
