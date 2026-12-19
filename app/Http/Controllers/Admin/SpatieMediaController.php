<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileNameNotAllowed;
use Spatie\MediaLibrary\MediaCollections\FileAdder;

class SpatieMediaController extends Controller
{
    public function create(Request $request, FileAdder $fileAdder)
    {
        Gate::authorize('file_create');
        $request->validate([
            'model_name' => 'required|string|in:File',
            'file_key' => 'required|string|in:filename',
            'bucket' => 'required|string|in:filename',
            'filename' => 'required|array|list|max:'.File::MAX_UPLOAD_BATCH,
            'replace_id' => 'sometimes|integer|min:1',
            'filename.*' => 'required|file|max:'.intdiv(config('media-library.max_file_size'), 1024),
        ]);

        $uploads = $request->file('filename');
        if ($request->has('replace_id')) {
            Gate::authorize('file_edit');
            File::where('created_by_id', $request->user()->id)->findOrFail($request->input('replace_id'));
            $request->validate(['filename' => 'size:1']);
        } else {
            File::checkCapacity($request->user()->id, count($uploads));
        }

        // Check every name before the first file is persisted.
        foreach ($uploads as $index => $upload) {
            try {
                $name = $fileAdder->defaultSanitizer($upload->getClientOriginalName());
            } catch (FileNameNotAllowed) {
                throw ValidationException::withMessages(["filename.$index" => 'This file type is not allowed.']);
            }
            if (strlen($name) > 255 || trim($name, '. ') === '' || strpbrk($name, ':*?"<>|') !== false) {
                throw ValidationException::withMessages(["filename.$index" => 'Please choose a valid file name.']);
            }
        }

        // Keep model_id null until the owner submits the folder form.
        $pending = new File();
        $pending->exists = true;
        $files = [];
        foreach ($uploads as $upload) {
            $media = $pending->addMedia($upload)
                ->withCustomProperties(['uploaded_by' => $request->user()->id])
                ->toMediaCollection('filename', 'private_uploads');
            $files[] = $media->only(['id', 'name', 'size']);
        }

        return response()->json(['files' => $files]);
    }
}
