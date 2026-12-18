<?php

namespace Tests\Feature;

use App\File;
use App\Folder;
use App\Models\User;
use App\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessIntegrityTest extends TestCase
{
    private User $owner;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        if (!app()->environment('testing') || !str_starts_with(config('database.connections.mysql.database'), 'larafile_r2_')) {
            $this->markTestSkipped('Requires a migrated, isolated larafile_r2_* MySQL test database.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertMatchesRegularExpression('/^larafile_r2_[a-z0-9]+$/', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertSame(0, DB::table('roles')->count());
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        foreach ([1, 2, 3, 4, 5] as $id) {
            DB::table('roles')->insert(['id' => $id, 'title' => "Role $id"]);
        }
        $this->owner = $this->account('owner', 2);
        $this->other = $this->account('other', 3);
        $this->actingAs($this->owner);
    }

    private function account(string $name, int $role): User
    {
        return User::forceCreate(['name' => $name, 'email' => "$name@example.test", 'role_id' => $role, 'password' => 'unused']);
    }

    public function test_payment_visibility(): void
    {
        foreach ([$this->owner, $this->other] as $user) {
            Payment::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'payment_amount' => 12]);
        }
        $this->get('/admin/payments')->assertOk()->assertSee($this->owner->email)->assertDontSee($this->other->email);
        $this->actingAs($this->account('admin', 1))->get('/admin/payments')
            ->assertOk()->assertSee($this->owner->email)->assertSee($this->other->email);
    }

    public function test_role_guard_and_atomic_bulk_delete(): void
    {
        $this->actingAs($this->account('admin', 1));
        Payment::create(['user_id' => $this->owner->id, 'role_id' => 4, 'payment_amount' => 10]);
        $this->deleteJson('/admin/roles/3')->assertStatus(422);
        $this->deleteJson('/admin/roles/2')->assertStatus(422);
        $this->postJson('/admin/roles_mass_destroy', ['ids' => [5, 4]])->assertStatus(422);
        $this->assertDatabaseHas('roles', ['id' => 5]);
        $this->deleteJson('/admin/roles/5')->assertRedirect();
        $this->assertDatabaseMissing('roles', ['id' => 5]);
        $this->expectException(QueryException::class);
        DB::table('roles')->where('id', 4)->delete();
    }

    public function test_duplicate_email_is_rejected_by_database(): void
    {
        $this->expectException(QueryException::class);
        $this->account('owner', 2);
    }

    public function test_only_owner_can_claim_upload_once_in_own_folder(): void
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Mine', 'created_by_id' => $this->owner->id]);
        $other = Folder::create(['name' => 'Other', 'created_by_id' => $this->other->id]);
        $this->postJson('/admin/spatie/media/upload', ['model_name' => 'User'])->assertStatus(422);
        $id = $this->postJson('/admin/spatie/media/upload', [
            'model_name' => 'File', 'bucket' => 'filename', 'file_key' => 'filename',
            'filename' => [UploadedFile::fake()->createWithContent('notes.txt', 'test')],
        ])->assertOk()->json('files.0.id');
        $data = ['folder_id' => $folder->id, 'filename_id' => [$id]];
        $foreign = ['folder_id' => $other->id, 'filename_id' => [$id]];
        $this->postJson('/admin/files', $foreign)->assertNotFound();
        $this->actingAs($this->other)->postJson('/admin/files', $foreign)->assertStatus(422);
        $this->assertDatabaseCount('files', 0);
        $this->actingAs($this->owner)->postJson('/admin/files', $data)->assertRedirect();
        $this->postJson('/admin/files', $data)->assertStatus(422);
        $file = File::sole();
        $this->assertSame($id, $file->media()->sole()->id);
        $this->putJson("/admin/files/{$file->id}", $foreign)->assertNotFound();
        $this->putJson("/admin/files/{$file->id}", [
            'folder_id' => $folder->id, 'filename_id' => [$id + 1],
        ])->assertStatus(422);
        $this->putJson("/admin/files/{$file->id}", $data + ['created_by_id' => $this->other->id])
            ->assertRedirect();
        $this->assertSame($this->owner->id, $file->refresh()->created_by_id);
        $this->get("/admin/{$file->uuid}/download")->assertDownload('notes.txt');
        $this->actingAs($this->other)->getJson("/admin/{$file->uuid}/download")->assertNotFound();
    }
}
