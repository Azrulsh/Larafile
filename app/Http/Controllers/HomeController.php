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
        $folders = Folder::where('created_by_id', $user->id);

        return view('home', [
            'fileCount' => (clone $files)->count(),
            'folderCount' => (clone $folders)->count(),
            'trashCount' => (clone $files)->onlyTrashed()->count(),
            'recent' => $files->with([
                'media' => fn ($query) => $query->where('collection_name', 'filename'),
                'folder' => fn ($query) => $query->where('created_by_id', $user->id),
            ])->latest('id')->limit(5)->get(),
        ]);
    }
}
