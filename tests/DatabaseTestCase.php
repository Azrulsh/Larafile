<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

abstract class DatabaseTestCase extends TestCase
{
    protected User $owner;
    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (!app()->environment('testing') || !str_starts_with(config('database.connections.mysql.database'), 'larafile_r2_')) {
            $this->markTestSkipped('Requires a migrated, isolated larafile_r2_* MySQL test database.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertMatchesRegularExpression('/^larafile_r2_[a-z0-9]+$/', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame(0, DB::table('roles')->count());
        // Let afterCommit callbacks run on application commits inside the test transaction.
        $transactions = new DatabaseTransactionsManager([DB::getDefaultConnection()]);
        $this->app->instance('db.transactions', $transactions);
        DB::connection()->setTransactionManager($transactions);
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        foreach ([1, 2, 3, 4, 5] as $id) {
            DB::table('roles')->insert(['id' => $id, 'title' => "Role $id"]);
        }
        $this->owner = $this->account('owner', 2);
        $this->other = $this->account('other', 3);
        $this->signIn($this->owner);
    }

    protected function signIn(User $user): self
    {
        // Each account needs a fresh session when auth.session checks the password hash.
        session()->invalidate();

        return $this->actingAs($user);
    }

    protected function account(string $name, int $role): User
    {
        return User::forceCreate(['name' => $name, 'email' => "$name@example.test", 'role_id' => $role, 'password' => 'unused']);
    }

    protected function upload(string $name, array $extra = [])
    {
        return $this->postJson('/admin/spatie/media/upload', $extra + [
            'model_name' => 'File', 'bucket' => 'filename', 'file_key' => 'filename',
            'filename' => [UploadedFile::fake()->createWithContent($name, str_repeat('a', 2048))],
        ]);
    }
}
