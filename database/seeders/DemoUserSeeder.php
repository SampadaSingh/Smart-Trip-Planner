<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class DemoUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Demo accounts may only be seeded in local or testing environments.');
        }

        $accounts = config('seed_accounts');

        foreach (['admin', 'traveler'] as $role) {
            if (($accounts[$role]['password'] ?? null) === '') {
                $accounts[$role]['password'] = null;
            }
            if (is_string($accounts[$role]['email'] ?? null)) {
                $accounts[$role]['email'] = Str::lower(trim($accounts[$role]['email']));
            }
        }

        Validator::make($accounts, [
            'admin' => ['required', 'array:name,email,password'],
            'traveler' => ['required', 'array:name,email,password'],
            '*.name' => ['required', 'string', 'max:120'],
            '*.email' => ['required', 'string', 'email', 'max:190', 'distinct'],
            '*.password' => ['nullable', 'string', 'min:8'],
        ])->validate();

        $results = DB::transaction(function () use ($accounts): array {
            $results = [];

            foreach (['admin', 'traveler'] as $role) {
                $account = $accounts[$role];
                $email = $account['email'];

                if (User::where('email', $email)->exists()) {
                    $results[] = ['email' => $email, 'created' => false];

                    continue;
                }

                $password = $account['password'] ?? Str::random(24);
                $user = new User;
                $user->forceFill([
                    'name' => $account['name'], 'email' => $email,
                    'password' => Hash::make($password), 'role' => $role,
                    'is_active' => true, 'preferred_currency' => 'NPR',
                    'nationality' => $role === 'traveler' ? 'nepali' : null,
                ])->save();

                if ($role === 'traveler') {
                    $user->preferences()->create([
                        'default_travel_pace' => 'balanced', 'default_currency' => 'NPR',
                        'indoor_outdoor_preference' => 'mixed',
                    ]);
                }

                $results[] = ['email' => $email, 'created' => true, 'role' => $role, 'password' => $password];
            }

            return $results;
        });

        // Show credentials only after the transaction commits, and only for
        // newly created local accounts. Reruns never reset an existing user.
        foreach ($results as $result) {
            if ($result['created']) {
                $this->command?->info("Created {$result['role']}: {$result['email']} | Password: {$result['password']}");
            } else {
                $this->command?->info("Existing account {$result['email']} left unchanged.");
            }
        }
    }
}
