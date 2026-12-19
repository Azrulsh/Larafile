<?php

namespace Tests\Feature;

use App\Models\User;
use App\Role;
use Database\Seeders\UserSeed;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\DatabaseTestCase;

class InstallationTest extends DatabaseTestCase
{
    public function test_seeding_restores_the_reserved_role_without_overwriting_existing_data(): void
    {
        Role::findOrFail(1)->delete();
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseHas('roles', ['id' => 1, 'title' => 'Administrator (can create other users)']);
        $this->assertDatabaseHas('roles', ['id' => 2, 'title' => 'Role 2']);
        $this->assertDatabaseMissing('users', ['role_id' => 1]);
    }

    public function test_mismatched_password_confirmation_leaves_no_administrator(): void
    {
        $password = bin2hex(random_bytes(16));
        try {
            $this->artisan('db:seed', ['--class' => UserSeed::class])
                ->expectsQuestion('Administrator name', 'Admin')
                ->expectsQuestion('Administrator email', 'admin@example.test')
                ->expectsQuestion('Password', $password)
                ->expectsQuestion('Confirm password', $password.'x')
                ->run();
            $this->fail('Expected password confirmation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('password', $exception->errors());
        }

        $this->assertDatabaseMissing('users', ['role_id' => 1]);
    }

    public function test_first_administrator_requires_an_explicit_password_and_cannot_be_reseeded(): void
    {
        $password = bin2hex(random_bytes(16));
        $this->artisan('db:seed', ['--class' => UserSeed::class])
            ->expectsQuestion('Administrator name', 'Admin')
            ->expectsQuestion('Administrator email', 'admin@example.test')
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();

        $admin = User::where('email', 'admin@example.test')->sole();
        $this->assertTrue($admin->isAdministrator());
        $this->assertTrue(Hash::check($password, $admin->password));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('An administrator already exists.');
        $this->seed(UserSeed::class);
    }
}
