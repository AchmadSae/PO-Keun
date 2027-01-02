<?php

namespace App\Domain\Core\Outlet\Http\Controllers;

use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Http\Requests\OutletRequest;
use App\Domain\Core\Outlet\Http\Resources\OutletResource;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Outlet\Services\OutletService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OutletController extends Controller
{
    public function __construct(private readonly OutletService $outlets) {}

    public function index(): Response
    {
        return Inertia::render('Dashboard/Outlets/Index', [
            'outlets' => Outlet::query()
                ->withCount('users')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (Outlet $outlet) => (new OutletResource($outlet))->resolve()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Dashboard/Outlets/Form', $this->formPayload(null));
    }

    public function store(OutletRequest $request): RedirectResponse
    {
        $this->outlets->create($request->attributesForOutlet(), $request->userIds() ?? [], $request->user());

        return to_route('outlets.index')->with('success', 'Outlet berhasil dibuat.');
    }

    public function edit(Outlet $outlet): Response
    {
        return Inertia::render('Dashboard/Outlets/Form', $this->formPayload($outlet));
    }

    public function update(OutletRequest $request, Outlet $outlet): RedirectResponse
    {
        $this->outlets->update($outlet, $request->attributesForOutlet(), $request->userIds(), $request->user());

        return to_route('outlets.index')->with('success', 'Outlet berhasil diperbarui.');
    }

    public function destroy(Outlet $outlet): RedirectResponse
    {
        $this->outlets->delete($outlet);

        return to_route('outlets.index')->with('success', 'Outlet berhasil dihapus.');
    }

    /** Switch the dashboard to another outlet the user may access. */
    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate(['outlet_id' => ['required', 'integer']]);
        $outlet = $this->outlets->assertCanSwitch($request->user(), (int) $validated['outlet_id']);

        $request->session()->put(ResolveCurrentOutlet::SESSION_KEY, $outlet->id);

        return back()->with('success', 'Sekarang bekerja di '.$outlet->name.'.');
    }

    private function formPayload(?Outlet $outlet): array
    {
        return [
            'outlet' => $outlet ? (new OutletResource($outlet))->detailed()->resolve() : null,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'profiles' => $this->outlets->enabledProfiles(),
        ];
    }
}
