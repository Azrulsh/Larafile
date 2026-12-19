<?php

namespace Tests\Unit;

use App\Models\User;
use App\Role;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserTest extends TestCase
{
    public function test_administration_and_quota_depend_on_a_resolved_role(): void
    {
        $user = new User(['role_id' => config('quickadmin.can_see_all_records_role_id')]);
        $user->setRelation('role', null);
        $this->assertFalse($user->isAdministrator());
        $this->assertTrue($user->hasFileLimit());

        $role = new Role();
        $user->setRelation('role', $role);
        $this->assertTrue($user->isAdministrator());
        $this->assertFalse($user->hasFileLimit());

        $user->role_id = config('quickadmin.default_role_id');
        $role->unlimited_files = true;
        $this->assertFalse($user->isAdministrator());
        $this->assertFalse($user->hasFileLimit());
        $role->unlimited_files = false;
        $this->assertTrue($user->hasFileLimit());
    }

    public function test_password_is_hashed_once_and_secrets_are_excluded_from_serialization(): void
    {
        $user = new User(['name' => 'Member', 'password' => 'test-password']);
        $hash = $user->password;
        $this->assertTrue(Hash::check('test-password', $hash));
        $user->password = $hash;
        $this->assertSame($hash, $user->password);
        $user->password = '';
        $this->assertSame($hash, $user->password);

        $user->remember_token = 'remember-test';
        $user->stripe_customer_id = 'cus_test';
        $data = $user->toArray();
        $this->assertSame('Member', $data['name']);
        foreach (['password', 'remember_token', 'stripe_customer_id'] as $key) {
            $this->assertArrayNotHasKey($key, $data);
        }
    }
}
