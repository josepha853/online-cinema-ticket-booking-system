<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Support\PasswordPolicy;

class CreateAdminUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cinema:create-admin';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the first administrator account securely';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = trim((string) $this->ask('Administrator name'));
        $email = strtolower(trim((string) $this->ask('Administrator email')));

        if ($name === '' || strlen($name) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $this->error('Enter a valid name and email address.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('A user with that email address already exists.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least 8 characters, with an uppercase letter, a number, and a symbol)');
        $confirmation = (string) $this->secret('Confirm password');

        if (! PasswordPolicy::accepts($password) || $password !== $confirmation) {
            $this->error('Passwords must match and contain at least 8 characters, an uppercase letter, a number, and a symbol.');

            return self::FAILURE;
        }

        $admin = User::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => 'admin',
            'status' => 'active',
        ]);
        $admin->email_verified_at = now();
        $admin->save();

        $this->info('Administrator created successfully.');

        return self::SUCCESS;
    }
}
