<?php

namespace Tests\Feature;

use App\File;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\DatabaseTestCase;

class DemoSeederTest extends DatabaseTestCase
{
    public function test_demo_can_be_repeated_and_downloads_are_private(): void
    {
        $disk = Storage::fake('private_uploads');
        $this->seed(DemoSeeder::class);
        $member = User::where('email', 'member@larafile.test')->sole();
        $this->seed(DemoSeeder::class);

        $this->assertSame($member->password, $member->fresh()->password);
        $this->assertTrue(User::where('email', 'admin@larafile.test')->sole()->isAdministrator());
        $this->assertFalse(User::where('email', 'plus@larafile.test')->sole()->hasFileLimit());
        $this->assertDatabaseCount('folders', 9);
        $this->assertSame(12, File::count());
        $this->assertSame(3, File::onlyTrashed()->count());
        $this->assertDatabaseCount('media', 15);
        $this->assertCount(15, $disk->allFiles());
        $this->assertDatabaseCount('payments', 3);

        $file = File::where('created_by_id', $member->id)->oldest('id')->firstOrFail();
        $url = "/admin/{$file->uuid}/download";
        $this->signIn($member)->get($url)->assertDownload('brief.txt');
        $this->signIn($this->other)->getJson($url)->assertNotFound();
    }

    public function test_existing_account_is_not_promoted_or_given_demo_content(): void
    {
        Storage::fake('private_uploads');
        $this->owner->update(['email' => 'admin@larafile.test']);
        $this->seed(DemoSeeder::class);

        $this->assertSame(2, $this->owner->fresh()->role_id);
        $this->assertDatabaseMissing('folders', ['created_by_id' => $this->owner->id]);
    }

    public function test_demo_is_blocked_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Demo data is restricted');
        (new DemoSeeder())->run();
    }
}
