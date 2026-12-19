<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Folder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFilesRequest;
use App\Http\Requests\Admin\UpdateFilesRequest;
use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class FilesController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Gate::allows('file_access'), 401);
        $query = File::filteredQuery($request);
        $trash = $request->query('show_deleted') == 1;
        if ($trash) {
            abort_unless(Gate::allows('file_delete'), 401);
            $query->onlyTrashed();
        }
        $files = $this->listing($query->with(['folder:id,name', 'listingMedia']), ['folder.name', 'media.file_name']);
        $userFilesCount = 0;
        if ($request->user()->hasFileLimit()) {
            // Only the unfiltered active list covers the entire quota.
            $userFilesCount = $trash || $request->filled('q')
                ? File::where('created_by_id', $request->user()->id)->count()
                : $files->total();
        }

        return view('admin.files.index', compact('files', 'userFilesCount'));
    }

    public function create()
    {
        abort_unless(Gate::allows('file_create'), 401);

        $limited = Auth::user()->hasFileLimit();
        $userFilesCount = $limited ? File::where('created_by_id', Auth::id())->count() : 0;
        if ($limited && $userFilesCount >= File::BASIC_LIMIT) {
            return redirect('/admin/files');
        }

        $folders = Folder::where('created_by_id', Auth::id())->pluck('name', 'id')->prepend(trans('quickadmin.qa_please_select'), '');

        return view('admin.files.create', compact('folders', 'userFilesCount', 'limited'));
    }

    public function store(StoreFilesRequest $request, FileService $files)
    {
        $files->store($request->user()->id, $request->validated('folder_id'), $request->validated('filename_id'));

        return redirect()->route('admin.files.index');
    }

    public function show($id)
    {
        Gate::authorize('file_view');
        $file = File::where('created_by_id', Auth::id())->findOrFail($id);

        return view('admin.files.show', compact('file'));
    }

    public function edit($id)
    {
        Gate::authorize('file_edit');
        $file = File::where('created_by_id', Auth::id())->findOrFail($id);
        $folders = Folder::where('created_by_id', Auth::id())->pluck('name', 'id');

        return view('admin.files.edit', compact('file', 'folders'));
    }

    public function update(UpdateFilesRequest $request, FileService $files, $id)
    {
        $files->update(
            $request->user()->id,
            $id,
            $request->validated('folder_id'),
            $request->validated('filename_id.0')
        );

        return redirect()->route('admin.files.index');
    }

    public function destroy($id)
    {
        abort_unless(Gate::allows('file_delete'), 401);
        $file = File::findOrFail($id);
        $file->deletePreservingMedia();

        return redirect()->route('admin.files.index');
    }

    public function massDestroy(Request $request): void
    {
        abort_unless(Gate::allows('file_delete'), 401);
        $ids = $this->selectedIds($request);
        foreach (File::whereKey($ids)->get() as $entry) {
            $entry->deletePreservingMedia();
        }
    }

    public function restore($id)
    {
        abort_unless(Gate::allows('file_delete'), 401);
        DB::transaction(function () use ($id) {
            $file = File::onlyTrashed()->lockForUpdate()->findOrFail($id);
            File::checkCapacity($file->created_by_id, 1);
            $file->restore();
        });

        return redirect()->route('admin.files.index');
    }

    public function perma_del($id)
    {
        abort_unless(Gate::allows('file_delete'), 401);
        $file = File::onlyTrashed()->findOrFail($id);
        $file->forceDelete();

        return redirect()->route('admin.files.index');
    }
}
