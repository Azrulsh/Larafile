<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SpatieMediaController extends Controller
{
    public function create(Request $request)
    {
        Gate::authorize('file_create');
        $request->validate([
            'model_name' => 'required|string|in:File',
            'file_key' => 'required|string|in:filename',
            'bucket' => 'required|string|in:filename',
            'filename' => 'required|array',
            'filename.*' => 'required|file|max:'.intdiv(config('media-library.max_file_size'), 1024),
        ]);

        // Keep model_id null until the owner submits the folder form.
        $pending = new File();
        $pending->exists = true;
        $files = [];
        foreach ($request->file('filename') as $upload) {
            $media = $pending->addMedia($upload)
                ->withCustomProperties(['uploaded_by' => $request->user()->id])
                ->toMediaCollection('filename', 'private_uploads');
            $files[] = $media->only(['id', 'name', 'size']);
        }

        return response()->json(['files' => $files]);
    }
}
