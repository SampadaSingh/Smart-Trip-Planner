<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    public function update(User $actor, array $data): void
    {
        DB::transaction(function () use ($actor, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('update', $user);

            if ($data['email'] !== $user->email) {
                if (! Hash::check($data['current_password'] ?? '', $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
                }

                Password::deleteToken($user);
                $user->email_verified_at = null;
                $user->remember_token = Str::random(60);
            }

            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'preferred_currency' => $data['preferred_currency'],
                'nationality' => $data['nationality'] ?? $user->nationality,
            ])->save();

            $preferences = [
                'default_travel_pace' => $data['default_travel_pace'],
                'default_currency' => $data['preferred_currency'],
                'indoor_outdoor_preference' => $data['indoor_outdoor_preference'],
            ];

            if (array_key_exists('preferred_trek_difficulty', $data)) {
                $preferences['preferred_trek_difficulty'] = $data['preferred_trek_difficulty'];
            }

            if (array_key_exists('default_transport_mode_id', $data)) {
                $preferences['default_transport_mode_id'] = $data['default_transport_mode_id'];
            }

            $user->preferences()->updateOrCreate([], $preferences);

            if (array_key_exists('interests', $data)) {
                $interests = [];
                foreach ($data['interests'] as $interest) {
                    $interests[$interest['tag_id']] = ['weight' => $interest['weight']];
                }
                $user->defaultInterests()->sync($interests);
            }
        });
    }
}
