<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('roles')]
    public function test_active_travelers_and_admins_can_change_their_own_password(string $role): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $user->forceFill(['role' => $role])->save();
        $oldToken = $user->remember_token;
        Password::createToken($user);

        $this->actingAs($user)->get(route('account.password.edit'))->assertOk()->assertSee('Confirm new password');
        $this->put(route('account.password.update'), [
            'current_password' => 'CurrentPass#123', 'password' => 'NewPassword#123', 'password_confirmation' => 'NewPassword#123',
        ])->assertRedirect(route('account.password.edit'))->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPassword#123', $user->fresh()->password));
        $this->assertNotSame($oldToken, $user->fresh()->remember_token);
        $this->assertSame($role, $user->fresh()->role);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertAuthenticatedAs($user);
        $this->get(route('account.password.edit'))->assertOk();
    }

    public static function roles(): array
    {
        return ['traveler' => ['traveler'], 'administrator' => ['admin']];
    }

    #[DataProvider('invalidPasswords')]
    public function test_invalid_password_changes_preserve_the_account_and_do_not_flash_secrets(array $changes, string $field): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $hash = $user->password;

        $response = $this->actingAs($user)->from(route('account.password.edit'))->put(route('account.password.update'), array_replace([
            'current_password' => 'CurrentPass#123', 'password' => 'NewPassword#123', 'password_confirmation' => 'NewPassword#123',
        ], $changes));

        $response->assertSessionHasErrors($field)->assertRedirect(route('account.password.edit'));
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
    }

    public static function invalidPasswords(): array
    {
        return [
            'incorrect current password' => [['current_password' => 'WrongPassword#123'], 'current_password'],
            'missing current password' => [['current_password' => ''], 'current_password'],
            'short new password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'different confirmation' => [['password_confirmation' => 'Mismatch#123'], 'password'],
            'reused password' => [['password' => 'CurrentPass#123', 'password_confirmation' => 'CurrentPass#123'], 'password'],
        ];
    }

    public function test_password_change_revokes_only_other_sessions_for_the_same_user(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $other = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'another-user', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'CurrentPass#123', 'password' => 'NewPassword#123', 'password_confirmation' => 'NewPassword#123',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertDatabaseHas('sessions', ['id' => 'another-user']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_sessions_with_an_old_password_hash_are_rejected(): void
    {
        $user = User::factory()->create(['password' => 'OriginalPass#123']);
        $oldHash = $user->password;
        $user->forceFill(['password' => 'ChangedPass#123'])->save();

        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])
            ->get(route('traveler.dashboard'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_guests_and_inactive_accounts_cannot_change_passwords(): void
    {
        $this->get(route('account.password.edit'))->assertRedirect(route('login'));
        $this->put(route('account.password.update'), [])->assertRedirect(route('login'));
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user)->get(route('account.password.edit'))->assertForbidden();
        $this->put(route('account.password.update'), [])->assertForbidden();
    }

    public function test_invalid_expired_and_reused_reset_tokens_cannot_change_passwords(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $hash = $user->password;
        $data = ['email' => $user->email, 'password' => 'ResetPassword#123', 'password_confirmation' => 'ResetPassword#123'];

        $this->post(route('password.update'), $data + ['token' => 'invalid-token'])->assertSessionHasErrors('email');
        $token = Password::createToken($user);
        $this->travel(61)->minutes();
        $this->post(route('password.update'), $data + ['token' => $token])->assertSessionHasErrors('email');
        $this->assertSame($hash, $user->fresh()->password);
        $this->travelBack();

        $valid = Password::createToken($user);
        $this->post(route('password.update'), $data + ['token' => $valid])->assertRedirect(route('login'));
        $newHash = $user->fresh()->password;
        $this->post(route('password.update'), $data + ['token' => $valid])->assertSessionHasErrors('email');
        $this->assertSame($newHash, $user->fresh()->password);
    }

    public function test_login_rejects_wrong_passwords_and_throttles_repeated_attempts(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'WrongPassword#123'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'CurrentPass#123'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_password_reset_revokes_existing_database_sessions_and_emits_updated_user(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $token = Password::createToken($user);
        DB::table('sessions')->insert(['id' => 'old-reset-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        Event::fake([PasswordReset::class]);

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $user->email, 'password' => 'ResetPass#123', 'password_confirmation' => 'ResetPass#123',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['id' => 'old-reset-device']);
        Event::assertDispatched(PasswordReset::class, fn ($event) => $event->user->id === $user->id && Hash::check('ResetPass#123', $event->user->password));
        $this->assertGuest();
    }

    public function test_login_primes_session_protection_before_the_first_workspace_visit(): void
    {
        $user = User::factory()->create(['password' => 'OriginalPass#123']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'OriginalPass#123'])
            ->assertRedirect(route('traveler.dashboard'));
        $user->fresh()->forceFill(['password' => 'ChangedElsewhere#123'])->save();
        Auth::forgetGuards();

        $this->get(route('traveler.dashboard'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_password_update_attempts_are_throttled_without_modifying_the_hash(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $hash = $user->password;
        $this->actingAs($user);
        $data = ['current_password' => 'WrongPassword#123', 'password' => 'NewPassword#123', 'password_confirmation' => 'NewPassword#123'];

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->put(route('account.password.update'), $data)->assertSessionHasErrors('current_password');
        }

        $this->put(route('account.password.update'), $data)->assertTooManyRequests();
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_password_change_hashes_the_literal_input_even_if_it_already_looks_hashed(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $literalPassword = Hash::make('A password-shaped value');

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'CurrentPass#123', 'password' => $literalPassword, 'password_confirmation' => $literalPassword,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($literalPassword, $user->fresh()->password));
        $this->assertNotSame($literalPassword, $user->fresh()->password);
    }
}
