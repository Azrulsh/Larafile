<?php

namespace App\Services;

use App\File;
use App\Folder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class FileService
{
    public function store(int $ownerId, int $folderId, array $mediaIds): void
    {
        DB::transaction(function () use ($ownerId, $folderId, $mediaIds) {
            File::checkCapacity($ownerId, count($mediaIds));
            $folder = $this->ownedFolder($ownerId, $folderId);

            foreach ($this->pendingUploads($ownerId, $mediaIds) as $media) {
                $file = File::create([
                    'uuid' => (string) Str::uuid(),
                    'folder_id' => $folder->id,
                    'created_by_id' => $ownerId,
                ]);
                $file->media()->save($media);
            }
        });
    }

    public function update(int $ownerId, string $fileId, int $folderId, ?int $mediaId): void
    {
        DB::transaction(function () use ($ownerId, $fileId, $folderId, $mediaId) {
            $folder = $this->ownedFolder($ownerId, $folderId);
            $file = File::where('created_by_id', $ownerId)->lockForUpdate()->findOrFail($fileId);
            if ($mediaId !== null) {
                $this->replaceAttachment($file, $ownerId, $mediaId);
            }
            $file->update(['folder_id' => $folder->id]);
        });
    }

    private function ownedFolder(int $ownerId, int $folderId): Folder
    {
        return Folder::where('created_by_id', $ownerId)->lockForUpdate()->findOrFail($folderId);
    }

    private function pendingUploads(int $ownerId, array $ids): Collection
    {
        $uploads = Media::whereKey($ids)
            ->where('model_type', (new File())->getMorphClass())
            ->whereNull('model_id')
            ->where('collection_name', 'filename')
            ->where('disk', 'private_uploads')
            ->orderBy('id')->lockForUpdate()->get();

        if ($uploads->count() !== count($ids) || $uploads->contains(
            fn (Media $media) => $media->getCustomProperty('uploaded_by') !== $ownerId
        )) {
            throw ValidationException::withMessages(['filename_id' => 'Invalid or expired upload.']);
        }

        return $uploads;
    }

    private function replaceAttachment(File $file, int $ownerId, int $mediaId): void
    {
        $current = $file->media()->where('collection_name', 'filename')->lockForUpdate()->get();
        if ($current->contains('id', $mediaId)) {
            return;
        }
        if ($current->count() > 1) {
            throw ValidationException::withMessages([
                'filename_id' => 'Review multiple existing attachments before replacing this file.',
            ]);
        }

        $file->media()->save($this->pendingUploads($ownerId, [$mediaId])->first());
        if ($old = $current->first()) {
            $old->model_id = null;
            $old->forgetCustomProperty('uploaded_by');
            $old->save();
            // Deleting the physical file cannot be rolled back.
            DB::afterCommit(fn () => $old->delete());
        }
    }
}
