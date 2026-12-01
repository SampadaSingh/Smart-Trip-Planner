<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class DemoUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeding_creates_active_admin_and_traveler_with_working_logins(): void
    {
        config(['seed_accounts.admin.password' => 'FixtureAdmin#123', 'seed_accounts.traveler.password' => 'FixtureTraveler#123']);

        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@smarttrip.test')->firstOrFail();
        $traveler = User::where('email', 'traveler@smarttrip.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('traveler', $traveler->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue($traveler->is_active);
        $this->assertTrue(Hash::check('FixtureAdmin#123', $admin->password));
        $this->assertTrue(Hash::check('FixtureTraveler#123', $traveler->password));
        $this->assertSame('balanced', $traveler->preferences->default_travel_pace);

        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'FixtureAdmin#123'])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $traveler->email, 'password' => 'FixtureTraveler#123'])->assertRedirect(route('traveler.dashboard'));
        $this->get(route('traveler.dashboard'))->assertOk();
    }

    public function test_repeated_seeding_never_promotes_or_resets_an_existing_account(): void
    {
        $existing = User::factory()->create(['email' => 'admin@smarttrip.test', 'name' => 'Existing traveler', 'password' => 'PreservedPass#123']);
        $existing->forceFill(['is_active' => false])->save();
        $hash = $existing->password;

        $this->seed(DemoUserSeeder::class);
        $traveler = User::where('email', 'traveler@smarttrip.test')->firstOrFail();
        $travelerHash = $traveler->password;
        $traveler->preferences()->update(['default_travel_pace' => 'relaxed']);
        $this->seed(DemoUserSeeder::class);

        $this->assertDatabaseCount('users', 2);
        $this->assertSame('traveler', $existing->fresh()->role);
        $this->assertFalse($existing->fresh()->is_active);
        $this->assertSame('Existing traveler', $existing->fresh()->name);
        $this->assertSame($hash, $existing->fresh()->password);
        $this->assertSame($travelerHash, $traveler->fresh()->password);
        $this->assertSame('relaxed', $traveler->fresh()->preferences->default_travel_pace);
    }

    public function test_generated_passwords_are_hashed_and_different_for_each_new_account(): void
    {
        config(['seed_accounts.admin.password' => null, 'seed_accounts.traveler.password' => '']);
        $this->assertSame(0, Artisan::call('db:seed', ['--class' => DemoUserSeeder::class]));

        preg_match_all('/Created (admin|traveler): ([^\r\n]+) \| Password: (\S+)/', Artisan::output(), $credentials, PREG_SET_ORDER);
        $this->assertCount(2, $credentials);
        $this->assertNotSame($credentials[0][3], $credentials[1][3]);
        foreach ($credentials as $credential) {
            $user = User::where('email', $credential[2])->firstOrFail();
            $this->assertTrue(Hash::check($credential[3], $user->password));
        }
    }

    public function test_direct_demo_seeding_is_rejected_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            (new DemoUserSeeder)->run();
            $this->fail('Demo seeding was allowed in production.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Demo accounts may only be seeded in local or testing environments.', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        (new DatabaseSeeder)->run();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_configured_emails_are_rejected_before_creating_accounts(): void
    {
        config(['seed_accounts.traveler.email' => 'ADMIN@smarttrip.test']);

        try {
            $this->seed(DemoUserSeeder::class);
            $this->fail('Identical account emails were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('admin.email', $exception->errors());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
