<?php

namespace Database\Seeders;

use App\File;
use App\Folder;
use App\Models\User;
use App\Payment;
use App\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is restricted to local and testing environments.');
        }

        $this->call(RoleSeed::class);
        $this->account('admin', 'Nadia Rahman', config('quickadmin.can_see_all_records_role_id'), [
            'Operations' => [
                'onboarding.txt' => "Create a member account.\nUpload a file.\nCheck download access.",
                'review-notes.txt' => "Review storage quotas and archive old project files.",
            ],
            'Reports' => ['team-summary.txt' => "Design: Aina\nEngineering: Daniel\nOperations: Nadia"],
        ]);
        $this->account('member', 'Aina Ismail', config('quickadmin.default_role_id'), [
            'Brand Refresh' => [
                'brief.txt' => "Design a new welcome page for the team portal.",
                'palette.txt' => "Ocean #155E75\nMint #A7F3D0\nSlate #334155",
            ],
            'Meeting Notes' => ['kickoff.txt' => "Aina will share two concepts before the next review."],
        ]);
        $this->account('plus', 'Daniel Tan', null, [
            'Portal Launch' => [
                'roadmap.txt' => "Week 1: Prototype\nWeek 2: Feedback\nWeek 3: Launch",
                'release-notes.txt' => "Added folder search and an updated welcome page.",
                'checklist.txt' => "Check mobile navigation, keyboard access and file downloads.",
            ],
            'QA Reports' => [
                'desktop.txt' => "Desktop review complete. All links open correctly.",
                'mobile.txt' => "Mobile review complete. Navigation fits a 360px screen.",
                'follow-up.txt' => "Schedule the next accessibility review with Aina.",
            ],
        ]);
    }

    private function account(string $alias, string $name, ?int $roleId, array $folders): void
    {
        $email = $alias.'@larafile.test';
        if (User::where('email', $email)->exists()) {
            $this->command->info("Skipped existing account $email");
            return;
        }

        $password = Str::random(20);
        $paths = [];
        try {
            DB::transaction(function () use ($email, $name, $password, $roleId, $folders, &$paths) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'role_id' => $roleId ?? $this->demoPlan()->id,
                ]);

                if ($roleId === null) {
                    foreach ([2, 1, 0] as $months) {
                        Payment::create([
                            'user_id' => $user->id,
                            'role_id' => $user->role_id,
                            'payment_amount' => $user->role->price,
                            'created_at' => now()->subMonthsNoOverflow($months),
                        ]);
                    }
                }

                foreach ($folders as $title => $documents) {
                    $folder = Folder::create(['created_by_id' => $user->id, 'name' => $title]);
                    foreach ($documents as $filename => $content) {
                        $paths[] = $this->document($folder, $filename, $content);
                    }
                }

                $archive = Folder::create(['created_by_id' => $user->id, 'name' => 'Old Drafts']);
                $paths[] = $this->document($archive, 'draft.txt', 'Draft for the archive.', true);
                $archive->delete();
            });
        } catch (Throwable $error) {
            // Database rollback does not remove files written by Media Library.
            if ($paths) {
                Storage::disk('private_uploads')->delete($paths);
            }
            throw $error;
        }

        $this->command->info("Created $email | Password: $password");
    }

    private function demoPlan(): Role
    {
        return Role::firstOrCreate([
            'title' => 'Demo Plus',
            'price' => '9.90',
            'unlimited_files' => true,
            'stripe_plan_id' => null,
        ]);
    }

    private function document(Folder $folder, string $name, string $content, bool $trashed = false): string
    {
        $file = File::create([
            'uuid' => (string) Str::uuid(),
            'folder_id' => $folder->id,
            'created_by_id' => $folder->created_by_id,
        ]);
        $media = $file->addMediaFromString($content."\n")
            ->usingFileName($name)
            ->withCustomProperties(['uploaded_by' => $folder->created_by_id])
            ->toMediaCollection('filename', 'private_uploads');
        if ($trashed) {
            $file->delete();
        }

        return $media->getPathRelativeToRoot();
    }
}
