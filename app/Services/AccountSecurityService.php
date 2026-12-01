<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountSecurityService
{
    public function changePassword(User $actor, string $currentPassword, string $password, string $sessionId): User
    {
        return DB::transaction(function () use ($actor, $currentPassword, $password, $sessionId): User {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('updatePassword', $user);

            if (! Hash::check($currentPassword, $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The password is incorrect.']);
            }

            $this->replacePassword($user, $password);
            Password::deleteToken($user);
            $this->deleteSessions($user, $sessionId);

            return $user;
        });
    }

    public function resetPassword(User $user, string $password): User
    {
        return DB::transaction(function () use ($user, $password): User {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->replacePassword($locked, $password);
            $this->deleteSessions($locked);

            return $locked;
        });
    }

    private function replacePassword(User $user, string $password): void
    {
        $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
    }

    private function deleteSessions(User $user, ?string $exceptSession = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSession !== null, fn ($query) => $query->where('id', '!=', $exceptSession))
            ->delete();
    }
}
