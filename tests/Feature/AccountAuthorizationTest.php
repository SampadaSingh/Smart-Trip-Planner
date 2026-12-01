<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('accounts')]
    public function test_account_and_trip_policies_enforce_owner_role_and_active_status(string $role, bool $active, bool $profile, bool $password): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['role' => $role, 'is_active' => $active])->save();
        $other = User::factory()->create();
        $trip = $owner->trips()->create(['title' => 'Private trip', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12']);

        $this->assertSame($profile, $owner->can('view', $owner));
        $this->assertSame($profile, $owner->can('update', $owner));
        $this->assertSame($password, $owner->can('updatePassword', $owner));
        $this->assertFalse($owner->can('update', $other));
        $this->assertFalse($owner->can('updatePassword', $other));
        $this->assertSame($profile, $owner->can('viewAny', Trip::class));
        $this->assertSame($profile, $owner->can('create', Trip::class));
        $this->assertSame($profile, $owner->can('view', $trip));
        $this->assertSame($profile, $owner->can('update', $trip));
        $this->assertSame($profile, $owner->can('delete', $trip));
        $this->assertFalse($other->can('view', $trip));
        $trip->delete();
        $this->assertFalse($owner->can('update', $trip));
    }

    public static function accounts(): array
    {
        return [
            'active traveler' => ['traveler', true, true, true],
            'inactive traveler' => ['traveler', false, false, false],
            'active admin' => ['admin', true, false, true],
            'inactive admin' => ['admin', false, false, false],
        ];
    }
}
