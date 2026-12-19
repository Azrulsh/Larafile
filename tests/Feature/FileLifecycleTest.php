<?php

namespace Tests\Feature;

use App\File;
use App\Folder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;

class FileLifecycleTest extends DatabaseTestCase
{
    private function storeFile(): File
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => $this->owner->id]);
        $id = $this->upload('summary.txt')->assertOk()->json('files.0.id');
        $this->post('/admin/files', ['folder_id' => $folder->id, 'filename_id' => [$id]])
            ->assertRedirect(route('admin.files.index'));

        return File::sole();
    }

    public function test_populated_user_tabs_have_matching_table_columns(): void
    {
        $this->storeFile();
        $this->signIn($this->account('admin', 1));
        $response = $this->get("/admin/users/{$this->owner->id}")->assertOk()->assertSee('summary');
        $document = new \DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        foreach (['folders', 'files'] as $tab) {
            $table = "//*[@id='$tab']//table";
            $columns = $xpath->query("$table/thead/tr/th")->length;
            $rows = $xpath->query("$table/tbody/tr[@data-entry-id]");
            $this->assertSame(1, $rows->length);
            $this->assertSame($columns, $xpath->query('./td', $rows->item(0))->length, $tab);
        }
    }

    public function test_folder_trash_only_lists_deleted_files_from_the_selected_folder(): void
    {
        $deleted = $this->storeFile();
        $active = File::factory()->create(['folder_id' => $deleted->folder_id]);
        $other = Folder::create(['name' => 'Other', 'created_by_id' => $this->owner->id]);
        File::factory()->create(['folder_id' => $other->id])->delete();
        $this->delete(route('admin.files.destroy', $deleted))->assertRedirect();

        $url = route('admin.folders.show', $deleted->folder_id);
        $this->get($url)->assertOk()
            ->assertViewHas('files', fn ($rows) => $rows->sole()->is($active));
        $trash = $this->get($url.'?show_deleted=1')->assertOk()
            ->assertViewHas('files', fn ($rows) => $rows->sole()->is($deleted))
            ->assertSee(route('admin.files.restore', $deleted))
            ->assertDontSee(route('admin.files.restore', $active))
            ->assertDontSee(route('admin.files.download', $deleted->uuid));

        $document = new \DOMDocument();
        $document->loadHTML($trash->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(3, $xpath->query('//table/thead/tr/th')->length);
        $this->assertSame(3, $xpath->query('//table/tbody/tr[@data-entry-id]/td')->length);
    }

    public function test_trash_restore_and_permanent_deletion_preserve_ownership_and_media(): void
    {
        $file = $this->storeFile();
        $media = $file->media()->sole();
        $path = $media->getPathRelativeToRoot();
        $disk = Storage::disk('private_uploads');
        $download = route('admin.files.download', $file->uuid);
        $restore = route('admin.files.restore', $file);
        $purge = route('admin.files.perma_del', $file);

        $this->deleteJson($purge)->assertNotFound();
        $this->delete("/admin/files/{$file->id}")->assertRedirect();
        $this->get($download)->assertNotFound();
        $disk->assertExists($path);

        $this->signIn($this->other);
        $this->postJson($restore)->assertNotFound();
        $this->deleteJson($purge)->assertNotFound();
        $this->assertSoftDeleted($file);
        $disk->assertExists($path);

        $this->signIn($this->owner);
        $this->post($restore)->assertRedirect();
        $this->postJson($restore)->assertNotFound();
        $this->get($download)->assertDownload('summary.txt');
        $this->delete("/admin/files/{$file->id}")->assertRedirect();
        $this->delete($purge)->assertRedirect();
        $this->assertModelMissing($file);
        $this->assertModelMissing($media);
        $disk->assertMissing($path);
        $this->deleteJson($purge)->assertNotFound();
    }

    public function test_folder_purge_rejects_conflicting_ownership_without_deleting_files(): void
    {
        $file = $this->storeFile();
        $folder = $file->folder;
        $media = $file->media()->sole();
        // Simulate an inconsistent legacy row without changing the signed-in owner.
        DB::table('files')->where('id', $file->id)->update(['created_by_id' => $this->other->id]);
        $this->delete(route('admin.folders.destroy', $folder))->assertRedirect();
        $this->deleteJson(route('admin.folders.perma_del', $folder))
            ->assertUnprocessable()->assertJsonValidationErrors('folder');
        $this->assertSoftDeleted($folder);
        $this->assertDatabaseHas('files', ['id' => $file->id, 'created_by_id' => $this->other->id]);
        $this->assertModelExists($media);
        Storage::disk('private_uploads')->assertExists($media->getPathRelativeToRoot());
    }

    public function test_folder_purge_removes_active_and_trashed_attachments_only_after_commit(): void
    {
        $active = $this->storeFile();
        $folder = $active->folder;
        $trashed = File::factory()->create(['folder_id' => $folder->id]);
        $trashed->addMediaFromString('old')->usingFileName('old.txt')->toMediaCollection('filename', 'private_uploads');
        $this->delete(route('admin.files.destroy', $trashed))->assertRedirect();
        $attachments = [$active->media()->sole(), $trashed->media()->sole()];
        $disk = Storage::disk('private_uploads');
        $unrelated = $this->upload('unclaimed.txt')->assertOk()->json('files.0.id');
        $url = route('admin.folders.perma_del', $folder);
        $this->delete(route('admin.folders.destroy', $folder))->assertRedirect();
        $this->signIn($this->other)->deleteJson($url)->assertNotFound();
        $this->signIn($this->owner);

        DB::beginTransaction();
        try {
            $this->delete($url)->assertRedirect();
            $this->assertModelMissing($folder);
            foreach ($attachments as $media) {
                $this->assertModelExists($media);
                $disk->assertExists($media->getPathRelativeToRoot());
            }
        } finally {
            DB::rollBack();
        }
        $this->assertSoftDeleted($folder);
        $this->assertNotSoftDeleted($active);
        $this->assertSoftDeleted($trashed);
        foreach ($attachments as $media) {
            $disk->assertExists($media->getPathRelativeToRoot());
        }

        $this->delete($url)->assertRedirect();
        $this->assertModelMissing($folder);
        $this->assertModelMissing($active);
        $this->assertModelMissing($trashed);
        foreach ($attachments as $media) {
            $this->assertModelMissing($media);
            $disk->assertMissing($media->getPathRelativeToRoot());
        }
        $this->assertDatabaseHas('media', ['id' => $unrelated, 'model_id' => null]);
        $this->deleteJson($url)->assertNotFound();
    }

    public function test_folder_restoration_cannot_be_replayed_or_performed_by_another_member(): void
    {
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => $this->owner->id]);
        $restore = route('admin.folders.restore', $folder);
        $purge = route('admin.folders.perma_del', $folder);
        $this->deleteJson($purge)->assertNotFound();
        $this->delete("/admin/folders/{$folder->id}")->assertRedirect();
        $this->signIn($this->other);
        $this->postJson($restore)->assertNotFound();
        $this->deleteJson($purge)->assertNotFound();
        $this->signIn($this->owner);
        $this->post($restore)->assertRedirect();
        $this->assertNotSoftDeleted($folder);
        $this->postJson($restore)->assertNotFound();
    }
}
