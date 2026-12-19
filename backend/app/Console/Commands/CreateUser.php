<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{   //php artisan devpilot:create-user --admin
    protected $signature = 'devpilot:create-user {--admin : Give the user admin rights}';

    protected $description = 'Create a DevPilot user. The password is typed interactively and never stored in config.';

    public function handle(): int
    {
        $data = [
            'name' => (string) $this->ask('Name'),
            'email' => (string) $this->ask('Email'),
            'password' => (string) $this->secret('Password (min. 12 characters)'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if ($this->secret('Repeat password') !== $data['password']) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        $user = new User($data);
        $user->is_admin = (bool) $this->option('admin');
        $user->save();

        $this->info("User {$user->email} created".($user->is_admin ? ' as admin.' : '.'));

        return self::SUCCESS;
    }
}
