<?php

namespace App\Domain\Core\Outlet\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Http\Requests\OutletRequest;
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
    public function __construct(
        private readonly OutletService $outlets,
        private readonly AuditLogService $auditLogService
    ) {}

    public function index(): Response
    {
        return Inertia::render('Dashboard/Outlets/Index', [
            'outlets' => Outlet::query()
                ->withCount('users')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (Outlet $outlet) => $this->transform($outlet)),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Dashboard/Outlets/Form', $this->formPayload(null));
    }

    public function store(OutletRequest $request): RedirectResponse
    {
        $outlet = $this->outlets->create($request->attributesForOutlet(), $request->userIds(), $request->user());

        $this->auditLogService->log(
            event: 'outlet.created',
            module: 'outlets',
            auditable: $outlet,
            description: 'Outlet dibuat.',
            after: $this->auditPayload($outlet),
        );

        return to_route('outlets.index')->with('success', 'Outlet berhasil dibuat.');
    }

    public function edit(Outlet $outlet): Response
    {
        return Inertia::render('Dashboard/Outlets/Form', $this->formPayload($outlet));
    }

    public function update(OutletRequest $request, Outlet $outlet): RedirectResponse
    {
        $before = $this->auditPayload($outlet);
        $this->outlets->update($outlet, $request->attributesForOutlet(), $request->userIds(), $request->user());

        $this->auditLogService->log(
            event: 'outlet.updated',
            module: 'outlets',
            auditable: $outlet,
            description: 'Outlet diperbarui.',
            before: $before,
            after: $this->auditPayload($outlet->fresh()),
        );

        return to_route('outlets.index')->with('success', 'Outlet berhasil diperbarui.');
    }

    public function destroy(Outlet $outlet): RedirectResponse
    {
        $before = $this->auditPayload($outlet);
        $this->outlets->delete($outlet);

        $this->auditLogService->log(
            event: 'outlet.deleted',
            module: 'outlets',
            auditable: $outlet,
            description: 'Outlet dihapus.',
            before: $before,
        );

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
            'outlet' => $outlet ? [
                ...$this->transform($outlet),
                'user_ids' => $outlet->users()->pluck('users.id')->all(),
                'profile_histories' => $outlet->profileHistories()->with('changedBy:id,name')->limit(10)->get()
                    ->map(fn ($history) => [
                        'from_profile' => $history->from_profile,
                        'to_profile' => $history->to_profile,
                        'changed_by' => $history->changedBy?->name,
                        'changed_at' => optional($history->changed_at)?->toIso8601String(),
                    ]),
            ] : null,
            'users' => User::query()->orderBy('name')->get(['id', 'name', 'email']),
            'profiles' => $this->outlets->enabledProfiles(),
        ];
    }

    private function transform(Outlet $outlet): array
    {
        return [
            'id' => $outlet->id,
            'code' => $outlet->code,
            'name' => $outlet->name,
            'address' => $outlet->address,
            'phone' => $outlet->phone,
            'business_profile' => $outlet->business_profile,
            'is_default' => $outlet->is_default,
            'active' => $outlet->active,
            'users_count' => $outlet->users_count ?? null,
        ];
    }

    private function auditPayload(Outlet $outlet): array
    {
        return [
            ...collect($outlet->only(['code', 'name', 'address', 'phone', 'business_profile', 'is_default', 'active']))->all(),
            'user_ids' => $outlet->users()->pluck('users.id')->sort()->values()->all(),
        ];
    }
}
