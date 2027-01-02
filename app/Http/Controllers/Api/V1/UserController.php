<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\Api\Pagination;
use App\Support\Auth\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    /** Daftar pengguna */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255']]);

        return Pagination::collection(
            User::query()->with('roles:id,name')
                ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(fn ($match) => $match
                    ->where('name', 'ilike', "%{$search}%")
                    ->orWhere('email', 'ilike', "%{$search}%")))
                ->latest()->orderByDesc('id'),
            $request,
            UserResource::class
        );
    }

    /** Detail pengguna */
    public function show(User $user): UserResource
    {
        return new UserResource($user);
    }

    /** Tambah pengguna */
    public function store(UserRequest $request): JsonResponse
    {
        $user = $this->users->create($request->user(), $request->validated(), $request->roles(), $request->file('avatar'), $request->field());

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    /** Ubah pengguna */
    public function update(UserRequest $request, User $user): UserResource
    {
        return new UserResource(
            $this->users->update($request->user(), $user, $request->validated(), $request->roles(), $request->file('avatar'), $request->field())
        );
    }

    /** Hapus pengguna */
    public function destroy(Request $request, User $user): Response
    {
        $this->users->delete($request->user(), [$user->id]);

        return response()->noContent();
    }
}
