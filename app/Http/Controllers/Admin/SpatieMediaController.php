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
            'replace_id' => 'sometimes|integer|min:1',
            'filename.*' => 'required|file|max:'.intdiv(config('media-library.max_file_size'), 1024),
        ]);

        if ($request->has('replace_id')) {
            Gate::authorize('file_edit');
            File::where('created_by_id', $request->user()->id)->findOrFail($request->input('replace_id'));
            $request->validate(['filename' => 'size:1']);
        } else {
            File::checkCapacity($request->user()->id, count($request->file('filename')));
        }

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
