<?php

namespace Tests\Feature;

use App\File;
use App\Folder;
use App\Models\User;
use App\Payment;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class AccessIntegrityTest extends DatabaseTestCase
{
    public function test_invalid_upload_batches_leave_no_pending_files(): void
    {
        Storage::fake('private_uploads');
        $this->upload('ignored.txt', ['filename' => [
            UploadedFile::fake()->createWithContent('notes.txt', 'notes'),
            UploadedFile::fake()->createWithContent('blocked.cgi.txt', 'text'),
        ]])->assertUnprocessable()->assertJsonValidationErrors('filename.1');
        $this->upload('invalid:name.txt')->assertUnprocessable()->assertJsonValidationErrors('filename.0');
        $this->upload('ignored.txt', ['filename' => [
            UploadedFile::fake()->create('large.txt', 10241),
        ]])->assertUnprocessable()->assertJsonValidationErrors('filename.0');
        $this->upload('ignored.txt', ['filename' => array_fill(0, 11, UploadedFile::fake()->create('a.txt', 1))])
            ->assertUnprocessable()->assertJsonValidationErrors('filename');
        $this->assertDatabaseCount('media', 0);
        $this->assertSame([], Storage::disk('private_uploads')->allFiles());
    }

    public function test_upload_throttling_is_scoped_to_the_account(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/admin/spatie/media/upload', [])->assertUnprocessable();
        }
        $this->postJson('/admin/spatie/media/upload', [])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->signIn($this->other)->postJson('/admin/spatie/media/upload', [])->assertUnprocessable();
    }

    public function test_reset_requests_hide_account_existence_and_limit_retries(): void
    {
        Notification::fake();
        auth()->logout();
        $url = '/password/email';
        $known = $this->postJson($url, ['email' => $this->owner->email])->assertOk();
        Notification::assertSentTo($this->owner, \Illuminate\Auth\Notifications\ResetPassword::class);
        $this->postJson($url, ['email' => 'missing@example.test'])->assertOk()->assertExactJson($known->json());
        for ($i = 0; $i < 3; $i++) {
            $this->postJson($url, ['email' => $this->owner->email])->assertOk()->assertExactJson($known->json());
        }
        $this->postJson($url, ['email' => $this->owner->email])->assertTooManyRequests();
        $this->post('/password/reset', ['token' => 'test-token'])
            ->assertSessionHasErrors('email')->assertSessionMissing('_old_input.token');
    }

    public function test_password_reset_requires_a_valid_single_use_token(): void
    {
        Notification::fake();
        auth()->logout();
        $this->post('/password/email', ['email' => $this->owner->email])->assertSessionHas('status');
        $notification = Notification::sent($this->owner, \Illuminate\Auth\Notifications\ResetPassword::class)->sole();
        $data = [
            'email' => $this->owner->email,
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ];
        $this->postJson('/password/reset', $data + ['token' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $data['token'] = $notification->token;
        $this->post('/password/reset', $data)->assertRedirect('/admin/home');
        $this->assertAuthenticatedAs($this->owner);
        $this->assertTrue(Hash::check($data['password'], $this->owner->refresh()->password));
        $this->post('/logout');
        $this->postJson('/password/reset', $data)->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_changing_password_rotates_session_and_rejects_stale_sessions(): void
    {
        $this->owner->password = Hash::make('original-password');
        $this->owner->save();
        $this->get('/admin/home')->assertOk();
        $session = session()->getId();
        $token = session()->token();
        $remember = $this->owner->getRememberToken();
        $stale = session('password_hash_web');
        $this->assertNotNull($stale);
        $this->patchJson('/change_password', [
            'current_password' => 'wrong-password',
            'new_password' => 'short',
            'new_password_confirmation' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password', 'new_password']);
        $this->patch('/change_password', [
            'current_password' => 'original-password',
            'new_password' => ' new password ',
            'new_password_confirmation' => ' new password ',
        ])->assertRedirect(route('auth.change_password'))->assertSessionHasNoErrors();
        $this->assertNotSame($session, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->assertNotSame($remember, $this->owner->refresh()->getRememberToken());
        $this->assertTrue(Hash::check(' new password ', $this->owner->password));
        $this->get('/admin/home')->assertOk();
        $this->withSession(['password_hash_web' => $stale])->get('/admin/home')
            ->assertRedirect(route('auth.login'));
        $this->assertGuest();
    }

    public function test_password_validation_never_flashes_credentials(): void
    {
        $this->patch('/change_password', [
            'current_password' => 'test-current',
            'new_password' => 'test-new',
            'new_password_confirmation' => 'different',
        ])->assertSessionHasErrors('new_password')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.new_password')
            ->assertSessionMissing('_old_input.new_password_confirmation');
    }

    public function test_password_forms_reject_non_string_credentials(): void
    {
        $invalid = array_fill(0, 6, 'invalid');
        $this->patchJson('/change_password', [
            'current_password' => $invalid,
            'new_password' => $invalid,
            'new_password_confirmation' => $invalid,
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password', 'new_password']);

        auth()->logout();
        $this->postJson('/register', [
            'name' => ['invalid'],
            'email' => 'invalid@example.test',
            'password' => $invalid,
            'password_confirmation' => $invalid,
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'password']);
        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.test']);
    }

    public function test_factories_link_files_and_payments_to_the_correct_account(): void
    {
        $file = File::factory()->create();
        $user = User::findOrFail($file->created_by_id);
        $this->assertTrue(\Illuminate\Support\Str::isUuid($file->uuid));
        $this->assertSame($user->id, $file->folder->created_by_id);
        $this->assertNotNull($user->role);

        $payment = Payment::factory()->create(['user_id' => $user->id]);
        $this->assertSame($user->role_id, $payment->role_id);
        $this->assertSame($user->id, $payment->user->id);
    }

    public function test_folder_writes_validate_names_and_ignore_submitted_ownership(): void
    {
        $this->post('/admin/folders', ['name' => 'Reports', 'created_by_id' => $this->other->id])
            ->assertRedirect(route('admin.folders.index'));
        $folder = Folder::sole();
        $this->assertSame($this->owner->id, $folder->created_by_id);
        $this->putJson("/admin/folders/{$folder->id}", ['name' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame('Reports', $folder->refresh()->name);

        $this->signIn($this->account('admin', 1))
            ->postJson('/admin/roles', ['title' => str_repeat('x', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_file_and_folder_filters_follow_the_current_user_and_admin_selection(): void
    {
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => $this->owner->id]);
        $file = File::factory()->create(['folder_id' => $folder->id]);
        $admin = $this->account('admin', 1);
        foreach (['folders' => $folder, 'files' => $file] as $resource => $record) {
            $url = "/admin/$resource";
            $this->signIn($this->owner)->get($url)->assertOk()
                ->assertViewHas($resource, fn ($rows) => $rows->total() === 1);
            $this->signIn($this->other)->get("$url?filter=all")->assertOk()
                ->assertViewHas($resource, fn ($rows) => $rows->total() === 0);
            $this->deleteJson("$url/{$record->id}")->assertNotFound();
            $this->signIn($admin)->get("$url?filter=my")->assertOk()
                ->assertViewHas($resource, fn ($rows) => $rows->total() === 0);
            $this->get($url)->assertViewHas($resource, fn ($rows) => $rows->total() === 0);
            $this->get("$url?filter=all")->assertOk()
                ->assertViewHas($resource, fn ($rows) => $rows->total() === 1);
        }
    }

    public function test_bulk_deletes_only_affect_files_and_folders_visible_to_the_member(): void
    {
        $mine = Folder::create(['name' => 'Mine', 'created_by_id' => $this->owner->id]);
        $other = Folder::create(['name' => 'Other', 'created_by_id' => $this->other->id]);
        $file = File::factory()->create(['folder_id' => $mine->id]);
        $foreign = File::factory()->create(['folder_id' => $other->id]);

        $this->postJson('/admin/files_mass_destroy', ['ids' => [(string) $file->id, (string) $foreign->id]])
            ->assertSuccessful();
        $this->assertSoftDeleted($file);
        $this->assertNotSoftDeleted($foreign);

        $this->postJson('/admin/folders_mass_destroy', ['ids' => [$mine->id, $other->id]])
            ->assertSuccessful();
        $this->assertSoftDeleted($mine);
        $this->assertNotSoftDeleted($other);
    }

    public function test_bulk_deletes_reject_malformed_or_duplicate_ids_before_writing(): void
    {
        $this->signIn($this->account('admin', 1));
        foreach (['files', 'folders', 'roles', 'users'] as $resource) {
            $url = "/admin/{$resource}_mass_destroy";
            $this->postJson($url, ['ids' => '1'])->assertUnprocessable()->assertJsonValidationErrors('ids');
            $this->postJson($url, ['ids' => [1, 1]])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        }
        $this->assertDatabaseHas('users', ['id' => $this->owner->id]);
    }

    public function test_dashboard_shows_only_the_current_accounts_recent_files_and_counts(): void
    {
        $admin = $this->account('admin', 1);
        $this->signIn($admin);
        $folder = Folder::create(['name' => 'Mine', 'created_by_id' => $admin->id]);
        $files = File::factory()->count(7)->create(['folder_id' => $folder->id]);
        $files->last()->delete();
        $other = Folder::create(['name' => 'Private folder', 'created_by_id' => $this->other->id]);
        File::factory()->create(['folder_id' => $other->id]);

        $this->get('/admin/home')->assertOk()
            ->assertViewHas('fileCount', 6)
            ->assertViewHas('folderCount', 1)
            ->assertViewHas('trashCount', 1)
            ->assertViewHas('recent', fn ($recent) => $recent->modelKeys() === $files->slice(1, 5)->reverse()->values()->modelKeys())
            ->assertDontSee('Private folder');

        $this->signIn($this->owner)->get('/admin/home')->assertOk()
            ->assertSee('No files yet')
            ->assertDontSee(route('admin.users.index'));
    }

    public function test_bulk_actions_target_the_current_resource_and_exclude_trash(): void
    {
        $this->signIn($this->account('admin', 1));
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => auth()->id()]);
        foreach (['folders', 'files', 'users', 'roles'] as $resource) {
            $this->get("/admin/$resource")->assertOk()
                ->assertSee('data-delete-url="'.route("admin.$resource.mass_destroy").'"', false);
        }

        $this->get("/admin/folders/{$folder->id}")->assertOk()
            ->assertSee('data-delete-url="'.route('admin.files.mass_destroy').'"', false);
        foreach (['folders', 'files'] as $resource) {
            $this->get("/admin/$resource?show_deleted=1")->assertOk()
                ->assertDontSee('data-delete-url=', false);
        }
    }

    public function test_native_forms_keep_csrf_methods_and_selected_values(): void
    {
        $this->signIn($this->account('admin', 1));
        $folder = Folder::create(['name' => 'R&D', 'created_by_id' => auth()->id()]);
        $user = $this->owner;
        $forms = [
            ['/admin/users/create', '/admin/users', 'POST'],
            ["/admin/users/{$user->id}/edit", "/admin/users/{$user->id}", 'PUT'],
            ['/admin/roles/create', '/admin/roles', 'POST'],
            ['/admin/roles/2/edit', '/admin/roles/2', 'PUT'],
            ['/admin/folders/create', '/admin/folders', 'POST'],
            ["/admin/folders/{$folder->id}/edit", "/admin/folders/{$folder->id}", 'PUT'],
            ['/admin/folders', "/admin/folders/{$folder->id}", 'DELETE'],
            ['/change_password', '/change_password', 'PATCH'],
            ['/admin/home', '/logout', 'POST'],
        ];
        foreach ($forms as [$page, $action, $method]) {
            $html = $this->get($page)->assertOk()->getContent();
            $document = new \DOMDocument();
            $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $form = $xpath->query("//form[@action='".url($action)."' and @method='POST']")->item(0);
            $this->assertNotNull($form, $page);
            $this->assertSame(csrf_token(), $xpath->evaluate('string(.//input[@name="_token"]/@value)', $form));
            $this->assertSame($method, $xpath->evaluate('string(.//input[@name="_method"]/@value)', $form) ?: 'POST');
        }

        $edit = "/admin/users/{$user->id}/edit";
        $this->get($edit)->assertSee('value="2" selected', false)->assertDontSee($user->password);
        $this->from($edit)->put("/admin/users/{$user->id}", [
            'name' => 'R&D "test"', 'email' => 'invalid', 'role_id' => '4', 'password' => 'private-input',
        ])->assertSessionHasErrors('email');
        $this->get($edit)->assertSee('R&D "test"')->assertSee('value="4" selected', false)
            ->assertDontSee('private-input');
        $this->get("/admin/files/create?folder_id={$folder->id}")->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('value="'.$folder->id.'" selected', false);
    }

    public function test_payment_visibility(): void
    {
        foreach ([$this->owner, $this->other] as $user) {
            Payment::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'payment_amount' => 12]);
        }
        $this->get('/admin/payments')->assertOk()->assertSee($this->owner->email)->assertDontSee($this->other->email);
        $this->signIn($this->account('admin', 1))->get('/admin/payments')
            ->assertOk()->assertSee($this->owner->email)->assertSee($this->other->email);
    }

    public function test_role_guard_and_atomic_bulk_delete(): void
    {
        $this->signIn($this->account('admin', 1));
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
        $this->signIn($this->other)->postJson('/admin/files', $foreign)->assertStatus(422);
        $this->assertDatabaseCount('files', 0);
        $this->signIn($this->owner)->postJson('/admin/files', $data)->assertRedirect();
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
        $this->signIn($this->other)->getJson("/admin/{$file->uuid}/download")->assertNotFound();
    }

    public function test_limit_on_batch_store_upload_and_restore(): void
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Mine', 'created_by_id' => $this->owner->id]);
        $this->get('/admin/files/create')->assertOk()->assertSee('const remaining = 5', false);
        $ids = [];
        foreach (range(1, 6) as $i) {
            $ids[] = $this->upload("$i.txt")->assertOk()->json('files.0.id');
        }
        $batch = fn ($items) => $this->postJson('/admin/files', [
            'folder_id' => $folder->id, 'filename_id' => $items,
        ]);
        $batch($ids)->assertStatus(422);
        $this->assertDatabaseCount('files', 0);
        $batch(array_slice($ids, 0, 5))->assertRedirect();
        $this->get('/admin/files/create')->assertRedirect('/admin/files');
        $this->upload('six.txt')->assertStatus(422);
        $file = File::firstOrFail();
        $this->delete("/admin/files/{$file->id}")->assertRedirect();
        $batch([$ids[5]])->assertRedirect();
        $this->postJson("/admin/files_restore/{$file->id}")->assertStatus(422);
        $this->assertSoftDeleted($file);
        $this->delete('/admin/files/'.File::firstOrFail()->id)->assertRedirect();
        $this->postJson("/admin/files_restore/{$file->id}")->assertRedirect();
        $this->get("/admin/{$file->uuid}/download")->assertDownload('1.txt');
        $this->assertSame(5, File::count());
    }

    public function test_second_insert_failure_rolls_back_the_whole_batch(): void
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Mine', 'created_by_id' => $this->owner->id]);
        $ids = [
            $this->upload('one.txt')->assertOk()->json('files.0.id'),
            $this->upload('two.txt')->assertOk()->json('files.0.id'),
        ];
        $attempts = 0;
        File::creating(function () use (&$attempts) {
            if (++$attempts === 2) {
                throw new \RuntimeException('Simulated second insert failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson('/admin/files', ['folder_id' => $folder->id, 'filename_id' => $ids]);
            $this->fail('Expected a failed insert.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated second insert failure', $error->getMessage());
        }
        $this->assertDatabaseCount('files', 0);
        foreach ($ids as $id) {
            $this->assertDatabaseHas('media', ['id' => $id, 'model_id' => null]);
        }
        $this->withExceptionHandling();
        $this->postJson('/admin/files', ['folder_id' => $folder->id, 'filename_id' => $ids])->assertRedirect();
        $this->assertDatabaseCount('files', 2);
        $this->assertSame(2, DB::table('media')->whereNotNull('model_id')->distinct()->count('model_id'));
    }

    public function test_edit_and_download_use_associated_media_and_enforce_ownership(): void
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Mine', 'created_by_id' => $this->owner->id]);
        $this->upload('unused.txt')->assertOk();
        $id = $this->upload('original.txt')->assertOk()->json('files.0.id');
        $this->postJson('/admin/files', ['folder_id' => $folder->id, 'filename_id' => [$id]])->assertRedirect();
        $file = File::sole();
        $url = "/admin/files/{$file->id}";
        $download = "/admin/{$file->uuid}/download";
        $this->get('/admin/files')->assertOk()->assertSee('original');
        $this->get($url)->assertOk()->assertSee('2 KB')->assertSee($download);
        $this->get("$url/edit")->assertOk()->assertSee('original');
        $downloadResponse = $this->get($download)->assertDownload('original.txt')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Frame-Options', 'DENY');
        $this->assertTrue($downloadResponse->headers->hasCacheControlDirective('private'));
        $this->assertTrue($downloadResponse->headers->hasCacheControlDirective('no-store'));
        $this->signIn($this->other)->getJson($url)->assertNotFound();
        $this->getJson("$url/edit")->assertNotFound();
        $this->signIn($this->owner);
        $new = $this->upload('new.txt', ['replace_id' => $file->id])->assertOk()->json('files.0.id');
        $this->putJson($url, ['folder_id' => $folder->id, 'filename_id' => [$new]])->assertRedirect();
        $this->assertSame($new, $file->media()->sole()->id);
        $this->get($download)->assertDownload('new.txt');
        Storage::disk('private_uploads')->delete("$new/new.txt");
        $this->getJson($download)->assertNotFound();
        $this->getJson('/admin/missing/download')->assertNotFound();
    }

    public function test_new_role_has_basic_access_without_management_privileges(): void
    {
        $member = $this->account('custom', 5);
        $this->signIn($member);
        $this->get('/admin/files/create')->assertOk()->assertSee('const remaining = 5', false);
        $this->get('/admin/folders')->assertOk();
        $this->get('/admin/payments')->assertOk();
        $this->assertFalse($member->can('role_delete'));
        $this->assertFalse($member->can('user_management_access'));
        $this->postJson('/admin/users', [])->assertForbidden();
        $member->role()->dissociate();
        $this->assertFalse($member->can('file_create'));
        $this->assertFalse($member->can('plan_access'));
    }

    public function test_registration_login_and_password_change_use_the_same_account(): void
    {
        auth()->logout();
        $credentials = ['email' => 'new@example.test', 'password' => 'initial-test-password'];
        $this->post('/register', $credentials + [
            'name' => 'New', 'role_id' => 1, 'password_confirmation' => $credentials['password'],
        ])->assertRedirect('/admin/home');
        $member = User::where('email', $credentials['email'])->sole();
        $this->assertSame(2, $member->role_id);
        $this->assertAuthenticatedAs($member);
        $this->post('/logout');
        $this->post('/login', $credentials)->assertRedirect('/admin/home');
        $this->patch('/change_password', [
            'current_password' => $credentials['password'],
            'new_password' => 'changed-test-password',
            'new_password_confirmation' => 'changed-test-password',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('changed-test-password', $member->refresh()->password));
    }

    public function test_admin_user_writes_restrict_fields_and_preserve_blank_password(): void
    {
        $this->signIn($this->account('admin', 1));
        $fields = ['name' => 'Example', 'email' => 'example@example.test', 'role_id' => 4];
        $this->postJson('/admin/users', $fields + [
            'password' => 'test-password', 'stripe_customer_id' => 'untrusted',
        ])->assertRedirect();
        $user = User::where('email', $fields['email'])->sole();
        $this->assertNull($user->stripe_customer_id);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('test-password', $user->password));
        $this->putJson("/admin/users/{$user->id}", $fields + ['password' => ''])->assertRedirect();
        $this->assertSame($user->password, $user->fresh()->password);
        $this->putJson("/admin/users/{$user->id}", ['role_id' => 999] + $fields)->assertJsonValidationErrors('role_id');
    }

    public function test_subscription_fields_persist_and_admin_role_cannot_be_purchased(): void
    {
        $user = auth()->user();
        $user->stripe_customer_id = 'local-test-id';
        $user->role_until = now()->addMonth();
        $user->save();
        $legacy = \App\User::findOrFail($user->id);
        $this->assertSame('local-test-id', $legacy->stripe_customer_id);
        $this->assertTrue($legacy->role_until->isFuture());
        $this->assertArrayNotHasKey('stripe_customer_id', $legacy->toArray());
        DB::table('roles')->where('id', 1)->update(['price' => 10]);
        $this->putJson('/admin/subscriptions/1')->assertForbidden();
        $this->assertSame(2, $user->fresh()->role_id);
    }

    private function stripe(array $responses): void
    {
        config(['services.stripe.secret' => 'sk_test_fake', 'services.stripe.key' => 'pk_test_fake']);
        DB::table('roles')->where('id', 3)->update(['price' => 10, 'stripe_plan_id' => 'price_local']);
        $client = $this->createMock(\Stripe\HttpClient\ClientInterface::class);
        $client->expects($this->exactly(count($responses)))->method('request')
            ->willReturnCallback(function ($method, $url, $headers, $params) use (&$responses) {
                [$endpoint, $body, $status] = array_shift($responses) + [2 => 200];
                $this->assertSame($endpoint, strtoupper($method).' '.parse_url($url, PHP_URL_PATH));
                if ($endpoint === 'POST /v1/customers/cus_local/sources') {
                    $this->assertSame('tok_test', $params['source']);
                }
                if ($endpoint === 'POST /v1/subscriptions/sub_local') {
                    $this->assertSame('si_local', $params['items'][0]['id']);
                    $this->assertSame('always_invoice', $params['proration_behavior']);
                }

                return [json_encode($body), $status, []];
            });
        \Stripe\ApiRequestor::setHttpClient($client);
        $this->beforeApplicationDestroyed(fn () => \Stripe\ApiRequestor::setHttpClient(null));
    }

    private function stripeSubscription(): array
    {
        return [
            'object' => 'subscription', 'id' => 'sub_local', 'status' => 'active',
            'customer' => 'cus_local', 'current_period_end' => time() + 86400,
            'metadata' => ['larafile_user_id' => (string) $this->owner->id],
            'items' => ['has_more' => false, 'data' => [['id' => 'si_local', 'price' => ['id' => 'price_local']]]],
            'latest_invoice' => [
                'object' => 'invoice', 'id' => 'in_local', 'customer' => 'cus_local',
                'subscription' => 'sub_local', 'currency' => 'usd', 'status' => 'paid', 'amount_paid' => 1000,
            ],
        ];
    }

    private function checkoutResponses(): array
    {
        return [
            ['GET /v1/prices/price_local', [
                'object' => 'price', 'id' => 'price_local', 'active' => true, 'currency' => 'usd',
                'unit_amount' => 1000, 'recurring' => ['interval' => 'month', 'interval_count' => 1],
            ]],
            ['POST /v1/customers', ['object' => 'customer', 'id' => 'cus_local']],
            ['GET /v1/subscriptions', ['object' => 'list', 'has_more' => false, 'data' => []]],
            ['POST /v1/customers/cus_local/sources', ['object' => 'card', 'id' => 'card_local']],
            ['POST /v1/subscriptions', $this->stripeSubscription()],
        ];
    }

    public function test_checkout_recovers_a_paid_subscription_after_a_local_rollback(): void
    {
        $responses = $this->checkoutResponses();
        // The retry finds the paid subscription instead of submitting a second charge.
        $this->stripe(array_merge($responses, [
            $responses[0],
            $responses[1],
            ['GET /v1/subscriptions', ['object' => 'list', 'has_more' => false, 'data' => [$this->stripeSubscription()]]],
        ]));

        $failOnce = true;
        User::updating(function (User $user) use (&$failOnce) {
            if ($failOnce && $user->isDirty('role_id')) {
                $failOnce = false;
                throw new \RuntimeException('Simulated account update failure');
            }
        });
        $url = '/admin/subscriptions/3';
        $payload = ['stripeToken' => 'tok_test'];
        $this->withoutExceptionHandling();
        try {
            $this->putJson($url, $payload);
            $this->fail('Expected the first account update to fail.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Simulated account update failure', $error->getMessage());
        } finally {
            $this->withExceptionHandling();
        }
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(2, $this->owner->refresh()->role_id);
        $this->assertNull($this->owner->stripe_customer_id);

        $this->putJson($url, $payload)->assertRedirect();
        $this->assertSame(3, $this->owner->refresh()->role_id);
        $this->assertSame('cus_local', $this->owner->stripe_customer_id);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['user_id' => $this->owner->id, 'stripe_invoice_id' => 'in_local']);
    }

    public function test_checkout_duplicate_submit_and_cancellation(): void
    {
        $this->stripe(array_merge($this->checkoutResponses(), [
            ['GET /v1/subscriptions', ['object' => 'list', 'has_more' => false, 'data' => [$this->stripeSubscription()]]],
            ['DELETE /v1/subscriptions/sub_local', ['object' => 'subscription', 'id' => 'sub_local', 'status' => 'canceled', 'customer' => 'cus_local']],
        ]));
        $url = '/admin/subscriptions/3';
        $this->get('/admin/subscriptions')->assertOk()->assertSee('pk_test_fake')->assertDontSee('sk_test_fake');
        $this->putJson($url, [])->assertJsonValidationErrors('stripeToken');
        $this->putJson($url, ['stripeToken' => 'tok_test'])->assertRedirect();
        $this->assertSame(3, $this->owner->refresh()->role_id);
        $this->assertTrue($this->owner->role_until->isFuture());
        $this->assertDatabaseHas('payments', ['stripe_invoice_id' => 'in_local', 'payment_amount' => 10]);
        $this->putJson($url, ['stripeToken' => 'tok_test'])->assertStatus(422);
        $this->assertDatabaseCount('payments', 1);
        $this->deleteJson($url)->assertRedirect();
        $this->assertSame(2, $this->owner->refresh()->role_id);
        $this->assertNull($this->owner->role_until);
    }

    public static function rejectedInvoices(): array
    {
        return [
            'wrong customer' => ['customer', 'cus_other'],
            'wrong subscription' => ['subscription', 'sub_other'],
            'wrong currency' => ['currency', 'eur'],
            'negative amount' => ['amount_paid', -1],
            'missing invoice ID' => ['id', null],
        ];
    }

    #[DataProvider('rejectedInvoices')]
    public function test_inconsistent_invoices_do_not_change_the_account(string $field, mixed $value): void
    {
        $responses = $this->checkoutResponses();
        $responses[4][1]['latest_invoice'][$field] = $value;
        $this->stripe($responses);
        $this->putJson('/admin/subscriptions/3', ['stripeToken' => 'tok_test'])
            ->assertUnprocessable()->assertJsonValidationErrors('subscription');
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(2, $this->owner->refresh()->role_id);
        $this->assertNull($this->owner->stripe_customer_id);
        $this->assertNull($this->owner->role_until);
    }

    public function test_unpaid_invoice_does_not_grant_access(): void
    {
        $responses = $this->checkoutResponses();
        $responses[4][1]['latest_invoice']['status'] = 'open';
        $this->stripe($responses);
        $this->putJson('/admin/subscriptions/3', ['stripeToken' => 'tok_test'])->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(2, $this->owner->refresh()->role_id);
    }

    public function test_stripe_error_preserves_role_and_hides_provider_details(): void
    {
        $this->stripe([['GET /v1/prices/price_local', [
            'error' => ['type' => 'invalid_request_error', 'message' => 'private provider details'],
        ], 400]]);
        $this->put('/admin/subscriptions/3', ['stripeToken' => 'tok_test'])->assertSessionHasErrors();
        $this->assertStringNotContainsString('private provider details', session('errors')->first());
        $this->assertSame(2, $this->owner->refresh()->role_id);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cancellation_rejects_an_unrelated_subscription(): void
    {
        $this->owner->stripe_customer_id = 'cus_local';
        $this->owner->role_id = 3;
        $this->owner->save();
        $subscription = $this->stripeSubscription();
        $subscription['metadata']['larafile_user_id'] = (string) $this->other->id;
        $this->stripe([['GET /v1/subscriptions', [
            'object' => 'list', 'has_more' => false, 'data' => [$subscription],
        ]]]);
        $this->deleteJson('/admin/subscriptions/3')->assertStatus(422);
        $this->assertSame(3, $this->owner->refresh()->role_id);
    }

    public function test_invalid_billing_and_media_routes_are_not_registered(): void
    {
        $this->stripe([]);
        $this->postJson('/admin/payments')->assertStatus(405);
        $this->getJson('/admin/subscriptions/3/edit')->assertNotFound();
        $this->postJson('/admin/spatie/media/remove')->assertNotFound();
        config(['services.stripe.secret' => null]);
        $this->putJson('/admin/subscriptions/3', ['stripeToken' => 'tok_test'])->assertStatus(422);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_plan_change_records_the_prorated_amount(): void
    {
        $this->owner->stripe_customer_id = 'cus_local';
        $this->owner->save();
        $responses = $this->checkoutResponses();
        unset($responses[1]);
        $current = $this->stripeSubscription();
        $current['items']['data'][0]['price']['id'] = 'price_previous';
        $responses[2][1]['data'][] = $current;
        $responses[4][0] .= '/sub_local';
        $responses[4][1]['latest_invoice']['amount_paid'] = 325;
        $this->stripe($responses);
        $this->putJson('/admin/subscriptions/3', ['stripeToken' => 'tok_test'])->assertRedirect();
        $this->assertDatabaseHas('payments', ['payment_amount' => 3.25]);
    }

    public function test_file_quota_reuses_only_the_unfiltered_active_total(): void
    {
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => $this->owner->id]);
        $files = File::factory()->count(4)->create(['folder_id' => $folder->id]);
        $files->first()->delete();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/files')->assertOk()->assertViewHas('userFilesCount', 3);
        DB::disableQueryLog();
        $counts = collect(DB::getQueryLog())->filter(
            fn ($query) => str_contains($query['query'], 'count(*)') && str_contains($query['query'], 'from `files`')
        );
        $this->assertCount(1, $counts);

        $this->get('/admin/files?q=unmatched')->assertOk()
            ->assertViewHas('files', fn ($rows) => $rows->total() === 0)
            ->assertViewHas('userFilesCount', 3);
        $this->get('/admin/files?show_deleted=1')->assertOk()
            ->assertViewHas('files', fn ($rows) => $rows->total() === 1)
            ->assertViewHas('userFilesCount', 3);
    }

    public function test_file_lists_load_only_display_metadata_for_filename_attachments(): void
    {
        Storage::fake('private_uploads');
        $folder = Folder::create(['name' => 'Reports', 'created_by_id' => $this->owner->id]);
        $file = File::factory()->create(['folder_id' => $folder->id]);
        $file->addMediaFromString('hello')->usingName('report')->usingFileName('report.txt')
            ->toMediaCollection('filename', 'private_uploads');
        $file->addMediaFromString('preview')->usingName('preview.txt')->usingFileName('preview.txt')
            ->toMediaCollection('preview', 'private_uploads');

        foreach (['/admin/home' => 'recent', '/admin/files' => 'files', "/admin/folders/{$folder->id}" => 'files'] as $url => $key) {
            $response = $this->get($url)->assertOk()->assertSee('report')->assertDontSee('preview.txt');
            $row = $response->viewData($key)->first();
            $this->assertTrue($row->relationLoaded('listingMedia'));
            $media = $row->listingMedia->sole();
            $this->assertSame('report.txt', $media->file_name);
            $this->assertSame(5, $media->size);
            $this->assertArrayNotHasKey('custom_properties', $media->getAttributes());
        }
    }

    public function test_file_listing_batches_relationships_and_preserves_search(): void
    {
        $folder = Folder::create(['name' => 'Other documents', 'created_by_id' => $this->other->id]);
        $this->signIn($this->other);
        $measure = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->get('/admin/files')->assertOk();
            DB::disableQueryLog();

            return [count(DB::getQueryLog()), $response];
        };
        $this->other->load('role');
        foreach (range(1, 30) as $i) {
            File::create(['uuid' => "document-$i", 'folder_id' => $folder->id, 'created_by_id' => $this->other->id]);
            if ($i === 1) {
                [$single] = $measure();
            }
        }
        [$many, $response] = $measure();
        $this->assertLessThanOrEqual($single + 1, $many);
        $response->assertViewHas('files', fn ($files) => $files->count() === 25 && $files->total() === 30);
        $this->get('/admin/files?page=2')->assertOk()
            ->assertViewHas('files', fn ($files) => $files->count() === 5);
        $this->get('/admin/files?q=nonexistent')->assertOk()
            ->assertViewHas('files', fn ($files) => $files->total() === 0);
        $this->get('/admin/files?q=documents')->assertOk()
            ->assertSee('q=documents', false);
        $this->get("/admin/folders/{$folder->id}?page=2")->assertOk()
            ->assertViewHas('files', fn ($files) => $files->count() === 5);
        $this->signIn($this->account('admin', 1));
        $this->get("/admin/users/{$this->other->id}?files=2&tab=files")->assertOk()
            ->assertViewHas('folders', fn ($folders) => $folders->count() === 1)
            ->assertViewHas('files', fn ($files) => $files->count() === 5);
    }

    public function test_search_respects_payment_ownership_and_trash_filters(): void
    {
        foreach ([$this->owner, $this->other] as $user) {
            Payment::create(['user_id' => $user->id, 'role_id' => $user->role_id, 'payment_amount' => 22]);
        }
        $this->get('/admin/payments?q=22')->assertOk()
            ->assertViewHas('payments', fn ($payments) => $payments->total() === 1)
            ->assertDontSee($this->other->email);
        $folder = Folder::create(['name' => 'Archived', 'created_by_id' => $this->owner->id]);
        $folder->delete();
        $this->get('/admin/folders?q=Archived')->assertOk()
            ->assertViewHas('folders', fn ($folders) => $folders->total() === 0);
        $this->get('/admin/folders?q=Archived&show_deleted=1')->assertOk()
            ->assertViewHas('folders', fn ($folders) => $folders->total() === 1);
        $this->signIn($this->account('admin', 1));
        $this->get('/admin/users?q=Role%202')->assertOk()->assertSee($this->owner->email)
            ->assertDontSee($this->other->email);
        $this->get('/admin/roles?q=Role%202')->assertOk()
            ->assertViewHas('roles', fn ($roles) => $roles->total() === 1);
        $this->get('/admin/roles/2?q=owner')->assertOk()->assertSee($this->owner->email);
    }
}
