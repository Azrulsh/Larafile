<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Folder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFoldersRequest;
use App\Http\Requests\Admin\UpdateFoldersRequest;
use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class FoldersController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Gate::allows('folder_access'), 401);
        $query = Folder::filteredQuery($request);
        if ($request->query('show_deleted') == 1) {
            abort_unless(Gate::allows('folder_delete'), 401);
            $query->onlyTrashed();
        }

        $folders = $this->listing($query, ['name']);
        return view('admin.folders.index', compact('folders'));
    }

    public function create()
    {
        abort_unless(Gate::allows('folder_create'), 401);

        return view('admin.folders.create');
    }

    public function store(StoreFoldersRequest $request)
    {
        abort_unless(Gate::allows('folder_create'), 401);
        Folder::create([
            'name' => $request->validated('name'),
            'created_by_id' => $request->user()->id,
        ]);

        return redirect()->route('admin.folders.index');
    }

    public function edit($id)
    {
        abort_unless(Gate::allows('folder_edit'), 401);

        $folder = Folder::findOrFail($id);

        return view('admin.folders.edit', compact('folder'));
    }

    public function update(UpdateFoldersRequest $request, $id)
    {
        abort_unless(Gate::allows('folder_edit'), 401);
        $folder = Folder::findOrFail($id);
        $folder->update($request->validated());

        return redirect()->route('admin.folders.index');
    }

    public function show($id)
    {
        abort_unless(Gate::allows('folder_view'), 401);

        $folder = Folder::findOrFail($id);
        $query = File::where('folder_id', $folder->id)->with('listingMedia');
        if (request('show_deleted') == 1) {
            abort_unless(Gate::allows('file_delete'), 401);
            $query->onlyTrashed();
        }
        $files = $this->listing($query, ['media.file_name']);
        $userFilesCount = Auth::user()->hasFileLimit() ? File::where('created_by_id', Auth::id())->count() : 0;

        return view('admin.folders.show', compact('folder', 'files', 'userFilesCount'));
    }

    public function destroy($id)
    {
        abort_unless(Gate::allows('folder_delete'), 401);
        $folder = Folder::findOrFail($id);
        $folder->delete();

        return redirect()->route('admin.folders.index');
    }

    public function massDestroy(Request $request): void
    {
        abort_unless(Gate::allows('folder_delete'), 401);
        $ids = $this->selectedIds($request);
        foreach (Folder::whereKey($ids)->get() as $entry) {
            $entry->delete();
        }
    }

    public function restore($id)
    {
        abort_unless(Gate::allows('folder_delete'), 401);
        $folder = Folder::onlyTrashed()->findOrFail($id);
        $folder->restore();

        return redirect()->route('admin.folders.index');
    }

    public function perma_del(FileService $files, $id)
    {
        abort_unless(Gate::allows('folder_delete') && Gate::allows('file_delete'), 401);
        $files->purgeFolder($id);

        return redirect()->route('admin.folders.index');
    }
}
