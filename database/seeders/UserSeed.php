<?php

namespace Database\Seeders;

use App\Models\User;
use App\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class UserSeed extends Seeder
{
    public function run(): void
    {
        $role = Role::findOrFail(config('quickadmin.can_see_all_records_role_id'));
        if (User::where('role_id', $role->id)->exists()) {
            throw new RuntimeException('An administrator already exists.');
        }

        $data = Validator::make([
            'name' => $this->command->ask('Administrator name'),
            'email' => $this->command->ask('Administrator email'),
            'password' => $this->command->secret('Password', false),
            'password_confirmation' => $this->command->secret('Confirm password', false),
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ])->validate();

        $data['password'] = Hash::make($data['password']);
        $data['role_id'] = $role->id;
        User::create($data);
    }
}
