<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'ees:create-platform-admin';

    protected $description = 'Create an EES Restaurant Manager platform administrator';

    public function handle(): int
    {
        $name = trim($this->ask('Administrator full name'));
        $email = strtolower(trim($this->ask('Administrator email')));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid name and email address are required.');
            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('This email already belongs to an account. No account was changed.');
            return self::FAILURE;
        }

        $password = $this->secret('Create administrator password');

        if (strlen((string) $password) < 12) {
            $this->error('Use a password of at least 12 characters.');
            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirm administrator password');

        if (!hash_equals((string) $password, (string) $confirmation)) {
            $this->error('The passwords do not match.');
            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'platform_admin',
        ]);

        $this->newLine();
        $this->info('Platform administrator created successfully.');
        $this->line('Sign in at /platform/login');

        return self::SUCCESS;
    }
}
