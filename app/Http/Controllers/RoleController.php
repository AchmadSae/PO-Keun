<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Requests\RoleRequest;
use App\Support\Auth\RoleService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    use FlashesRefusals;

    public function __construct(private readonly RoleService $roles) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // get all role data
        $roles = Role::query()
            ->with('permissions')
            ->when(request()->search, fn ($query) => $query->whereLike('name', '%'.request()->search.'%'))
            ->select('id', 'name')
            ->latest()
            ->paginate(7)
            ->withQueryString();

        // get all permission data
        $permissions = Permission::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        // render view
        return Inertia::render('Dashboard/Roles/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(RoleRequest $request)
    {
        $this->roles->create($request->user(), $request->validated('name'), $request->permissions(), $request->field());

        return back();
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(RoleRequest $request, Role $role)
    {
        $this->roles->update($request->user(), $role, $request->validated('name'), $request->permissions(), $request->field());

        return back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Role $role)
    {
        return $this->orFlash(function () use ($role) {
            $this->roles->delete($role);

            return back();
        });
    }
}
