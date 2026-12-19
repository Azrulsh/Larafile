<?php

namespace App\Http\Controllers;

use App\File;
use App\Folder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        if (!$user->can('file_access') || !$user->can('folder_access')) {
            return view('home');
        }

        $files = File::where('created_by_id', $user->id);
        $counts = (clone $files)->withTrashed()->toBase()
            ->selectRaw('COUNT(*) AS total, COUNT(deleted_at) AS trashed')
            ->first();

        return view('home', [
            'fileCount' => $counts->total - $counts->trashed,
            'folderCount' => Folder::where('created_by_id', $user->id)->count(),
            'trashCount' => (int) $counts->trashed,
            'recent' => $files->select(['id', 'folder_id'])->with([
                'listingMedia',
                'folder' => fn ($query) => $query->select(['id', 'name'])->where('created_by_id', $user->id),
            ])->latest('id')->limit(5)->get(),
        ]);
    }
}
