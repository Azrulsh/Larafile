<?php

namespace App\Http\Controllers\Admin;

use App\File;
use Illuminate\Support\Facades\Request;
use Illuminate\Http\Request as NRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFilesRequest;
use App\Http\Requests\Admin\UpdateFilesRequest;
use App\Folder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Illuminate\Support\Facades\Session;

class FilesController extends Controller
{
    /**
     * Display a listing of File.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (!Gate::allows('file_access')) {
            return abort(401);
        }
        if ($filterBy = Request::get('filter')) {
            if ($filterBy == 'all') {
                Session::put('File.filter', 'all');
            } elseif ($filterBy == 'my') {
                Session::put('File.filter', 'my');
            }
        }

        if (request('show_deleted') == 1) {
            if (!Gate::allows('file_delete')) {
                return abort(401);
            }
            $query = File::onlyTrashed();
        } else {
            $query = File::query();
        }
        $files = $this->listing($query->with(['folder:id,name', 'media']), ['folder.name', 'media.file_name']);
        $userFilesCount = Auth::user()->hasFileLimit() ? File::where('created_by_id', Auth::id())->count() : 0;

        return view('admin.files.index', compact('files', 'userFilesCount'));
    }

    /**
     * Show the form for creating new File.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (!Gate::allows('file_create')) {
            return abort(401);
        }
        
        $limited = Auth::user()->hasFileLimit();
        $userFilesCount = File::where('created_by_id', Auth::getUser()->id)->count();
        if ($limited && $userFilesCount >= File::BASIC_LIMIT) {
            return redirect('/admin/files');
        }

        $folders = Folder::where('created_by_id', Auth::id())->pluck('name', 'id')->prepend(trans('quickadmin.qa_please_select'), '');

        return view('admin.files.create', compact('folders', 'userFilesCount', 'limited'));
    }

    /**
     * Store a newly created File in storage.
     *
     * @param  \App\Http\Requests\StoreFilesRequest $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreFilesRequest $request)
    {
        Gate::authorize('file_create');
        DB::transaction(function () use ($request) {
            $ids = $request->input('filename_id');
            File::checkCapacity(Auth::id(), count($ids));
            $folder = $this->ownedFolder($request->input('folder_id'));
            $uploads = $this->pendingUploads($ids);

            foreach ($uploads as $media) {
                $file = File::create([
                    'uuid' => (string) Str::uuid(),
                    'folder_id' => $folder->id,
                    'created_by_id' => Auth::id(),
                ]);
                $file->media()->save($media);
            }
        });

        return redirect()->route('admin.files.index');
    }

    private function pendingUploads(array $ids)
    {
        $uploads = Media::whereKey($ids)
            ->where('model_type', (new File())->getMorphClass())
            ->whereNull('model_id')
            ->where('collection_name', 'filename')
            ->where('disk', 'private_uploads')
            ->orderBy('id')->lockForUpdate()->get();

        if ($uploads->count() !== count($ids) || $uploads->contains(
            fn ($media) => $media->getCustomProperty('uploaded_by') !== Auth::id()
        )) {
            throw ValidationException::withMessages(['filename_id' => 'Invalid or expired upload.']);
        }

        return $uploads;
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

    public function update(UpdateFilesRequest $request, $id)
    {
        Gate::authorize('file_edit');
        DB::transaction(function () use ($request, $id) {
            $folder = $this->ownedFolder($request->input('folder_id'));
            $file = File::where('created_by_id', Auth::id())->lockForUpdate()->findOrFail($id);
            $mediaId = $request->input('filename_id.0');
            if ($mediaId !== null) {
                $current = $file->media()->where('collection_name', 'filename')->lockForUpdate()->get();
                if (!$current->contains('id', $mediaId)) {
                    if ($current->count() > 1) {
                        throw ValidationException::withMessages(['filename_id' => 'Review multiple existing attachments before replacing this file.']);
                    }
                    $replacement = $this->pendingUploads([$mediaId])->first();
                    $file->media()->save($replacement);
                    foreach ($current as $old) {
                        $old->model_id = null;
                        $old->forgetCustomProperty('uploaded_by');
                        $old->save();
                        // Spatie removes the physical file on delete, which cannot be rolled back.
                        DB::afterCommit(fn () => $old->delete());
                    }
                }
            }
            $file->update(['folder_id' => $folder->id]);
        });

        return redirect()->route('admin.files.index');
    }

    private function ownedFolder($id): Folder
    {
        return Folder::where('created_by_id', Auth::id())->lockForUpdate()->findOrFail($id);
    }

    /**
     * Remove File from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if (!Gate::allows('file_delete')) {
            return abort(401);
        }
        $file = File::findOrFail($id);
        $file->deletePreservingMedia();

        return redirect()->route('admin.files.index');
    }

    /**
     * Delete all selected File at once.
     *
     * @param Request $request
     */
    public function massDestroy(NRequest $request)
    {
        if (!Gate::allows('file_delete')) {
            return abort(401);
        }
        if ($request->input('ids')) {
            $entries = File::whereIn('id', $request->input('ids'))->get();

            foreach ($entries as $entry) {
                $entry->deletePreservingMedia();
            }
        }
    }


    /**
     * Restore File from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function restore($id)
    {
        if (!Gate::allows('file_delete')) {
            return abort(401);
        }
        DB::transaction(function () use ($id) {
            $file = File::onlyTrashed()->lockForUpdate()->findOrFail($id);
            File::checkCapacity($file->created_by_id, 1);
            $file->restore();
        });

        return redirect()->route('admin.files.index');
    }

    /**
     * Permanently delete File from storage.
     *
     * @param  int $id
     * @return \Illuminate\Http\Response
     */
    public function perma_del($id)
    {
        if (!Gate::allows('file_delete')) {
            return abort(401);
        }
        $file = File::onlyTrashed()->findOrFail($id);
        $file->forceDelete();

        return redirect()->route('admin.files.index');
    }
}
