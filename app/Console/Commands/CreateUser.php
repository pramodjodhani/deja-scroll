<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateUser extends Command
{
    protected $signature = 'deja:user {email?} {--name=}';

    protected $description = 'Create the login (or reset its password). Déjà Scroll has a single user.';

    public function handle(): int
    {
        $email = $this->argument('email') ?? $this->ask('Email');
        $password = $this->secret('Password (min 10 characters)');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 10) {
            $this->error('Need a valid email and a password of at least 10 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => $this->option('name') ?? strstr($email, '@', true), 'password' => $password],
        );

        $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated')." login for {$email}.");

        return self::SUCCESS;
    }
}
