<?php

namespace Tests\Feature;

use App\Models\InterestTag;
use App\Models\TransportMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_saves_selected_interests_active_transport_and_supported_currency(): void
    {
        $user = User::factory()->create();
        $tag = InterestTag::create(['name' => 'Heritage', 'slug' => 'heritage']);
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving']);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'preferred_currency' => 'usd',
            'default_transport_mode_id' => $mode->id,
            'interest_tag_ids' => [(string) $tag->id],
        ]))->assertRedirect(route('traveler.profile'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'preferred_currency' => 'USD']);
        $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id, 'default_currency' => 'USD', 'default_transport_mode_id' => $mode->id]);
        $this->assertDatabaseHas('user_interest_preferences', ['user_id' => $user->id, 'tag_id' => $tag->id, 'weight' => 1]);
    }

    public function test_preferred_trek_difficulty_is_saved_kept_when_omitted_and_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, ['preferred_trek_difficulty' => 'moderate']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id, 'preferred_trek_difficulty' => 'moderate']);
        $this->get(route('traveler.profile'))->assertOk()->assertSee('name="preferred_trek_difficulty"', false);

        $this->put(route('traveler.profile.update'), $this->payload($user))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id, 'preferred_trek_difficulty' => 'moderate']);

        $this->put(route('traveler.profile.update'), $this->payload($user, ['preferred_trek_difficulty' => 'extreme']))
            ->assertSessionHasErrors('preferred_trek_difficulty');
        $this->put(route('traveler.profile.update'), $this->payload($user, ['preferred_trek_difficulty' => '']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_preferences', ['user_id' => $user->id, 'preferred_trek_difficulty' => null]);
    }

    public function test_preferences_can_be_replaced_preserved_when_omitted_and_explicitly_cleared(): void
    {
        $user = User::factory()->create();
        $first = InterestTag::create(['name' => 'Culture', 'slug' => 'culture']);
        $second = InterestTag::create(['name' => 'Nature', 'slug' => 'nature']);
        $user->defaultInterests()->attach($first->id, ['weight' => '1.0000']);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'interests_present' => '1', 'interest_tag_ids' => [$second->id],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('user_interest_preferences', ['user_id' => $user->id, 'tag_id' => $first->id]);
        $this->assertDatabaseHas('user_interest_preferences', ['user_id' => $user->id, 'tag_id' => $second->id, 'weight' => 1]);

        $this->put(route('traveler.profile.update'), $this->payload($user))->assertSessionHasNoErrors();
        $this->assertSame(1, $user->defaultInterests()->count());

        $this->put(route('traveler.profile.update'), $this->payload($user, ['interests_present' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->defaultInterests()->count());
    }

    public function test_old_numeric_weights_show_as_equal_selections_without_weight_inputs(): void
    {
        $user = User::factory()->create();
        [$low, $high, $zero] = array_map(fn ($name) => InterestTag::create(['name' => $name, 'slug' => strtolower($name)]), ['Culture', 'Nature', 'Food']);
        $user->defaultInterests()->attach([$low->id => ['weight' => '0.4000'], $high->id => ['weight' => '0.7000'], $zero->id => ['weight' => '0']]);

        $page = $this->actingAs($user)->get(route('traveler.profile'))->assertOk()
            ->assertSee('Choose the interests that should guide your trip suggestions.')
            ->assertDontSee('[weight]', false)->assertDontSee('importance');
        $this->assertSame([$low->id, $high->id], collect($page->viewData('selectedInterestIds'))->sort()->values()->all());
        $this->assertSame(2, substr_count($page->getContent(), ' checked'));
    }

    #[DataProvider('invalidPreferences')]
    public function test_invalid_preferences_do_not_modify_the_account(array $values, string $field): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, $values))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => $user->name, 'preferred_currency' => 'NPR']);
        $this->assertDatabaseCount('user_preferences', 0);
    }

    public static function invalidPreferences(): array
    {
        return [
            'unsupported three-letter currency' => [['preferred_currency' => 'ZZZ'], 'preferred_currency'],
            'missing transport' => [['default_transport_mode_id' => 999999], 'default_transport_mode_id'],
            'unknown interest' => [['interest_tag_ids' => [999999]], 'interest_tag_ids.0'],
            'malformed interest' => [['interest_tag_ids' => ['malformed']], 'interest_tag_ids.0'],
            'interests not a list' => [['interest_tag_ids' => 'culture'], 'interest_tag_ids'],
        ];
    }

    public function test_inactive_catalog_choices_and_duplicate_tags_are_rejected(): void
    {
        $user = User::factory()->create();
        $tag = InterestTag::create(['name' => 'Unavailable', 'slug' => 'unavailable', 'is_active' => false]);
        $mode = TransportMode::create(['name' => 'Unavailable mode', 'mode_code' => 'unavailable', 'is_active' => false]);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'default_transport_mode_id' => $mode->id,
            'interest_tag_ids' => [$tag->id, $tag->id],
        ]))->assertSessionHasErrors(['default_transport_mode_id', 'interest_tag_ids.0']);

        $this->assertDatabaseCount('user_interest_preferences', 0);
    }

    public function test_email_changes_require_reauthentication_and_clear_verification_and_reset_tokens(): void
    {
        $user = User::factory()->create(['password' => 'CurrentPass#123']);
        $remember = $user->remember_token;
        Password::createToken($user);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'email' => 'changed@example.test',
        ]))->assertSessionHasErrors('current_password');
        $this->assertSame($user->email, $user->fresh()->email);

        $this->put(route('traveler.profile.update'), $this->payload($user, [
            'email' => 'changed@example.test', 'current_password' => 'CurrentPass#123',
        ]))->assertRedirect(route('traveler.profile'))->assertSessionHasNoErrors();

        $this->assertSame('changed@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNotSame($remember, $user->fresh()->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_email_reauthentication_rechecks_the_current_database_password(): void
    {
        $user = User::factory()->create(['password' => 'OriginalPass#123']);
        $user->fresh()->forceFill(['password' => 'ChangedElsewhere#123'])->save();

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'email' => 'rejected@example.test', 'current_password' => 'OriginalPass#123',
        ]))->assertSessionHasErrors('current_password');

        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_profile_ignores_forged_owner_role_and_password_fields(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $hash = $user->password;

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'name' => 'Only my profile', 'user_id' => $other->id, 'role' => 'admin', 'is_active' => false, 'password' => 'InjectedPass#123',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Only my profile', $user->fresh()->name);
        $this->assertSame('traveler', $user->fresh()->role);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame($other->name, $other->fresh()->name);
        $this->assertDatabaseMissing('user_preferences', ['user_id' => $other->id]);
    }

    public function test_profile_escapes_catalog_names_and_shows_only_active_choices(): void
    {
        $user = User::factory()->create();
        InterestTag::create(['name' => '<script>alert(1)</script>', 'slug' => 'escaped']);
        InterestTag::create(['name' => 'Inactive interest', 'slug' => 'inactive', 'is_active' => false]);
        TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving']);

        $this->actingAs($user)->get(route('traveler.profile'))->assertOk()
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Driving')->assertDontSee('Inactive interest');
    }

    public function test_duplicate_active_interests_are_rejected(): void
    {
        $user = User::factory()->create();
        $tag = InterestTag::create(['name' => 'Culture', 'slug' => 'culture']);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user, [
            'interest_tag_ids' => [$tag->id, $tag->id],
        ]))->assertSessionHasErrors('interest_tag_ids.0');

        $this->assertDatabaseCount('user_interest_preferences', 0);
        $this->assertDatabaseCount('user_preferences', 0);
    }

    public function test_transport_default_is_preserved_if_omitted_and_cleared_if_explicitly_empty(): void
    {
        $user = User::factory()->create();
        $mode = TransportMode::create(['name' => 'Driving', 'mode_code' => 'driving', 'routing_profile' => 'driving']);
        $user->preferences()->create(['default_transport_mode_id' => $mode->id]);

        $this->actingAs($user)->put(route('traveler.profile.update'), $this->payload($user))->assertSessionHasNoErrors();
        $this->assertSame($mode->id, $user->fresh()->preferences->default_transport_mode_id);

        $this->put(route('traveler.profile.update'), $this->payload($user, ['default_transport_mode_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->preferences->default_transport_mode_id);
    }

    private function payload(User $user, array $changes = []): array
    {
        return array_replace([
            'name' => $user->name, 'email' => $user->email, 'preferred_currency' => 'NPR',
            'default_travel_pace' => 'balanced', 'indoor_outdoor_preference' => 'mixed',
        ], $changes);
    }
}
