<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'monitor:admin
        {--name= : Full name}
        {--email= : Login email}
        {--password= : Password (prompted if left out)}';

    protected $description = 'Create an admin user (or make an existing user an admin)';

    public function handle(): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        $email = $this->option('email') ?: text('Email', required: true);
        $password = $this->option('password') ?: password('Password (at least 8 characters)', required: true);

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => strtolower($email)]);
        $existed = $user->exists;

        $user->fill([
            'name' => $name,
            'password' => $password,
            'role' => UserRole::Admin,
            'receives_alerts' => true,
        ])->save();

        $this->info(($existed ? 'Updated' : 'Created')." admin {$user->email}. Log in at ".url('/'));

        return self::SUCCESS;
    }
}
