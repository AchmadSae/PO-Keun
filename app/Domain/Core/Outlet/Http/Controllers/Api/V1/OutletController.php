<?php

namespace App\Domain\Core\Outlet\Http\Controllers\Api\V1;

use App\Domain\Core\Outlet\Http\Requests\OutletRequest;
use App\Domain\Core\Outlet\Http\Resources\OutletResource;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class OutletController extends Controller
{
    public function __construct(private readonly OutletService $outlets) {}

    /** Daftar outlet toko */
    public function index(Request $request): AnonymousResourceCollection
    {
        return Pagination::collection(
            Outlet::query()->withCount('users')->orderByDesc('is_default')->orderBy('name')->orderBy('id'),
            $request,
            OutletResource::class
        );
    }

    /** Pilihan pengguna dan profil bisnis untuk form outlet */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            /** @var list<array{id: int, name: string, email: string}> */
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email'])->map->only(['id', 'name', 'email']),
            /** @var list<string> */
            'business_profiles' => $this->outlets->enabledProfiles(),
        ]]);
    }

    /** Detail outlet, penggunanya, dan riwayat profil bisnis */
    public function show(Outlet $outlet): OutletResource
    {
        return $this->detail($outlet);
    }

    /** Tambah outlet */
    public function store(OutletRequest $request): JsonResponse
    {
        $outlet = $this->outlets->create($request->attributesForOutlet(), $request->userIds() ?? [], $request->user());

        return $this->detail($outlet)->response()->setStatusCode(201);
    }

    /** Ubah outlet */
    public function update(OutletRequest $request, Outlet $outlet): OutletResource
    {
        return $this->detail($this->outlets->update($outlet, $request->attributesForOutlet(), $request->userIds(), $request->user()));
    }

    /** Hapus outlet */
    public function destroy(Outlet $outlet): Response
    {
        $this->outlets->delete($outlet);

        return response()->noContent();
    }

    private function detail(Outlet $outlet): OutletResource
    {
        return (new OutletResource($outlet->loadCount('users')))->detailed();
    }
}
