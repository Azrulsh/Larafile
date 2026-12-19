<?php

namespace Database\Seeders;

use App\Role;
use Illuminate\Database\Seeder;

class RoleSeed extends Seeder
{
    public function run(): void
    {
        foreach ([
            config('quickadmin.can_see_all_records_role_id') => 'Administrator (can create other users)',
            config('quickadmin.default_role_id') => 'Simple user',
        ] as $id => $title) {
            Role::firstOrCreate(['id' => $id], ['title' => $title]);
        }
    }
}
