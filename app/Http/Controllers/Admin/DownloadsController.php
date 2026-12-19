<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Gate;

class DownloadsController extends Controller
{
    public function download($uuid)
    {
        Gate::authorize('file_view');
        $file = File::where('uuid', $uuid)->where('created_by_id', auth()->id())->firstOrFail();
        $media = $file->media()->where('collection_name', 'filename')
            ->where('disk', 'private_uploads')->firstOrFail();
        $path = $media->getPath();
        abort_unless(is_file($path), 404);

        return response()->download($path, $media->file_name, [
            'Content-Type' => 'application/octet-stream',
        ])->setPrivate();
    }
}
