<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Give (or take) the admin page: php artisan slidequest:admin someone@example.com */
class MakeAdmin extends Command
{
    protected $signature = 'slidequest:admin {login : email or username} {--remove : take admin away} {--quiet-missing : no error when there is no such user}';

    protected $description = 'Make a user an admin (or not)';

    public function handle(): int
    {
        $login = mb_strtolower(trim($this->argument('login')));
        $user = User::where('email', $login)->orWhere('username', $login)->first();
        if ($user === null) {
            if ($this->option('quiet-missing')) {
                return self::SUCCESS;
            }
            $this->error("No user {$login}.");

            return self::FAILURE;
        }
        $user->forceFill(['is_admin' => ! $this->option('remove')])->save();
        $this->info($user->username.($user->is_admin ? ' is now an admin.' : ' is no longer an admin.'));

        return self::SUCCESS;
    }
}
