<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Create a staff login: php artisan pwc:create-user
 * (replaces make:filament-user, which asks for an email instead of a username)
 */
class CreateUser extends Command
{
    protected $signature = 'pwc:create-user
        {--username= : Login username}
        {--name= : Full name}
        {--email= : Email (optional)}
        {--role= : Role, e.g. registrar, teacher, hr_officer}
        {--password= : Password (asked for if left out)}';

    protected $description = 'Create a staff user who signs in with a username';

    public function handle(): int
    {
        $roles = Role::query()->orderBy('name')->pluck('name')->all();

        $data = [
            'username' => $this->option('username') ?? text('Username', required: true),
            'name' => $this->option('name') ?? text('Full name', required: true),
            'email' => ($this->option('email') ?? text('Email (optional)')) ?: null,
            'role' => $this->option('role') ?? select('Role', $roles),
            'password' => $this->option('password') ?? password('Password (at least 8 characters)', required: true),
        ];

        $validator = Validator::make($data, [
            'username' => ['required', 'alpha_dash', 'min:3', 'max:50', 'unique:users,username'],
            'name' => ['required', 'max:255'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'role' => ['required', 'in:'.implode(',', $roles)],
            'password' => ['required', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create(collect($data)->except('role')->all());
        $user->assignRole($data['role']);

        $this->info("Created {$user->username} ({$data['role']}). Sign in at ".url('/admin'));

        return self::SUCCESS;
    }
}
