<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRolesRequest;
use App\Http\Requests\Admin\UpdateRolesRequest;
use App\Payment;
use App\Role;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RolesController extends Controller
{
    public function index()
    {
        abort_unless(Gate::allows('role_access'), 401);

        $roles = $this->listing(Role::query(), ['title']);

        return view('admin.roles.index', compact('roles'));
    }

    public function create()
    {
        abort_unless(Gate::allows('role_create'), 401);

        return view('admin.roles.create');
    }

    public function store(StoreRolesRequest $request)
    {
        abort_unless(Gate::allows('role_create'), 401);
        Role::create($request->validated());

        return redirect()->route('admin.roles.index');
    }

    public function edit($id)
    {
        abort_unless(Gate::allows('role_edit'), 401);
        $role = Role::findOrFail($id);

        return view('admin.roles.edit', compact('role'));
    }

    public function update(UpdateRolesRequest $request, $id)
    {
        abort_unless(Gate::allows('role_edit'), 401);
        $role = Role::findOrFail($id);
        $role->update($request->validated());

        return redirect()->route('admin.roles.index');
    }

    public function show($id)
    {
        abort_unless(Gate::allows('role_view'), 401);

        $role = Role::findOrFail($id);
        $users = $this->listing(User::where('role_id', $id), ['name', 'email']);

        return view('admin.roles.show', compact('role', 'users'));
    }

    public function destroy($id)
    {
        abort_unless(Gate::allows('role_delete'), 401);
        abort_unless(ctype_digit((string) $id), 404);
        $this->deleteRoles([$id]);

        return redirect()->route('admin.roles.index');
    }

    public function massDestroy(Request $request): void
    {
        abort_unless(Gate::allows('role_delete'), 401);
        $this->deleteRoles($this->selectedIds($request));
    }

    private function deleteRoles(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            $roles = Role::whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($roles->count() === count($ids), 404);
            if ($roles->contains('id', config('quickadmin.default_role_id'))
                || $roles->contains('id', config('quickadmin.can_see_all_records_role_id'))
                || User::whereIn('role_id', $ids)->exists()
                || Payment::whereIn('role_id', $ids)->exists()) {
                throw ValidationException::withMessages([
                    'ids' => 'System roles and roles in use cannot be deleted.',
                ]);
            }
            $roles->each->delete();
        });
    }
}
