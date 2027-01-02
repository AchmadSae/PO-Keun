<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Support\Auth\UserService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    use FlashesRefusals;

    public function __construct(private readonly UserService $users) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // get all users data
        $users = User::query()
            ->with('roles')
            ->when(request()->search, fn ($query) => $query->whereLike('name', '%'.request()->search.'%'))
            ->select('id', 'name', 'avatar', 'email')
            ->latest()
            ->paginate(7)
            ->withQueryString();

        // render view
        return Inertia::render('Dashboard/Users/Index', [
            'users' => $users,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        // get all role data
        $roles = Role::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        // render view
        return Inertia::render('Dashboard/Users/Create', [
            'roles' => $roles,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(UserRequest $request)
    {
        $this->users->create($request->user(), $request->validated(), $request->roles(), $request->file('avatar'), $request->field());

        return to_route('users.index');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        // get all role data
        $roles = Role::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        // load relationship
        $user->load(['roles' => fn ($query) => $query->select('id', 'name'), 'roles.permissions' => fn ($query) => $query->select('id', 'name')]);

        // render view
        return Inertia::render('Dashboard/Users/Edit', [
            'roles' => $roles,
            'user' => $user,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UserRequest $request, User $user)
    {
        $this->users->update($request->user(), $user, $request->validated(), $request->roles(), $request->file('avatar'), $request->field());

        return to_route('users.index');
    }

    /**
     * Remove one user, or a comma separated list of them.
     */
    public function destroy(Request $request, $id)
    {
        return $this->orFlash(function () use ($request, $id) {
            $this->users->delete($request->user(), array_map('intval', explode(',', $id)));

            return back();
        });
    }
}
