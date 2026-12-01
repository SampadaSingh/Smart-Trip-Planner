<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PromoteUserToAdmin extends Command
{
    protected $signature = 'app:promote-admin {email : The email address of an existing account}';

    protected $description = 'Grant administrator access to an existing account';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account was found with that email address.');

            return self::FAILURE;
        }

        if (! $user->is_active) {
            $this->error('An inactive account cannot be promoted.');

            return self::FAILURE;
        }

        $user->role = 'admin';
        $user->save();

        $this->info('Administrator access granted to '.$user->email.'.');

        return self::SUCCESS;
    }
}
