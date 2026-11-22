<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeSuperadmin extends Command
{
    protected $signature = 'platform:superadmin {email} {--name=}';

    protected $description = 'Create a superadmin, or promote an existing user to superadmin';

    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $password = Str::password(20);
            $user = User::create([
                'name' => $this->option('name') ?: Str::before($email, '@'),
                'email' => $email,
                'password' => $password,
            ]);
            $this->line("Created {$email}. One-time password (change after login): {$password}");
        }

        $user->forceFill(['is_superadmin' => true])->save();
        $this->info("{$email} is now a superadmin. Set up MFA on first login at /admin.");

        return self::SUCCESS;
    }
}
