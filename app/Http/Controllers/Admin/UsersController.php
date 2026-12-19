<?php

namespace App\Http\Controllers\Admin;

use App\File;
use App\Folder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUsersRequest;
use App\Http\Requests\Admin\UpdateUsersRequest;
use App\Models\User;
use App\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class UsersController extends Controller
{
    public function index()
    {
        abort_unless(Gate::allows('user_access'), 401);

        $users = $this->listing(User::with('role:id,title'), ['name', 'email', 'role.title']);

        return view('admin.users.index', compact('users'));
    }

    private function roleOptions(): Collection
    {
        return Role::pluck('title', 'id')->prepend(trans('quickadmin.qa_please_select'), '');
    }

    public function create()
    {
        abort_unless(Gate::allows('user_create'), 401);

        $roles = $this->roleOptions();

        return view('admin.users.create', compact('roles'));
    }

    public function store(StoreUsersRequest $request)
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);
        User::create($data);

        return redirect()->route('admin.users.index');
    }

    public function edit($id)
    {
        abort_unless(Gate::allows('user_edit'), 401);

        $roles = $this->roleOptions();

        $user = User::findOrFail($id);

        return view('admin.users.edit', compact('user', 'roles'));
    }

    public function update(UpdateUsersRequest $request, $id)
    {
        $user = User::findOrFail($id);
        $data = $request->validated();
        if ($request->filled('password')) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        $user->update($data);

        return redirect()->route('admin.users.index');
    }

    public function show($id)
    {
        abort_unless(Gate::allows('user_view'), 401);

        $user = User::with('role:id,title')->findOrFail($id);
        $folders = $this->listing(Folder::where('created_by_id', $id), ['name'], 'folders');
        $files = $this->listing(
            File::where('created_by_id', $id)->with(['folder:id,name', 'listingMedia']),
            ['folder.name', 'media.file_name'],
            'files'
        );

        return view('admin.users.show', compact('user', 'folders', 'files'));
    }

    public function destroy($id)
    {
        abort_unless(Gate::allows('user_delete'), 401);
        $user = User::findOrFail($id);
        $user->delete();

        return redirect()->route('admin.users.index');
    }

    public function massDestroy(Request $request): void
    {
        abort_unless(Gate::allows('user_delete'), 401);
        $ids = $this->selectedIds($request);
        foreach (User::whereKey($ids)->get() as $entry) {
            $entry->delete();
        }
    }
}
