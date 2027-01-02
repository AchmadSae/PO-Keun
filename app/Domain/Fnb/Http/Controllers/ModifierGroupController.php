<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Fnb\Http\Requests\ModifierGroupRequest;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Services\ModifierGroupService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class ModifierGroupController extends Controller
{
    public function __construct(
        private readonly ModifierGroupService $modifierGroupService
    ) {}

    public function index()
    {
        $groups = ModifierGroup::query()
            ->withCount(['modifiers', 'products'])
            ->orderBy('name')
            ->paginate(10);

        return Inertia::render('Dashboard/ModifierGroups/Index', ['groups' => $groups]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/ModifierGroups/Create', $this->modifierGroupService->formPayload());
    }

    public function store(ModifierGroupRequest $request)
    {
        $this->modifierGroupService->create($request->payload());

        return redirect()->route('modifier-groups.index')->with('success', 'Grup modifier berhasil dibuat.');
    }

    public function edit(ModifierGroup $modifierGroup)
    {
        $modifierGroup->load(['modifiers', 'products:id,title']);

        return Inertia::render('Dashboard/ModifierGroups/Edit', [
            ...$this->modifierGroupService->formPayload(),
            'group' => [
                'id' => $modifierGroup->id,
                'name' => $modifierGroup->name,
                'min_select' => $modifierGroup->min_select,
                'max_select' => $modifierGroup->max_select,
                'is_required' => (bool) $modifierGroup->is_required,
                'modifiers' => $modifierGroup->modifiers->map(fn ($modifier) => [
                    'id' => $modifier->id,
                    'name' => $modifier->name,
                    'price_delta' => $modifier->price_delta,
                    'is_active' => (bool) $modifier->is_active,
                ])->values()->all(),
                'product_ids' => $modifierGroup->products->pluck('id')->values()->all(),
            ],
        ]);
    }

    public function update(ModifierGroupRequest $request, ModifierGroup $modifierGroup)
    {

        $this->modifierGroupService->update($modifierGroup, $request->payload());

        return redirect()->route('modifier-groups.index')->with('success', 'Grup modifier berhasil diperbarui.');
    }

    public function destroy(ModifierGroup $modifierGroup)
    {
        $this->modifierGroupService->delete($modifierGroup);

        return back()->with('success', 'Grup modifier berhasil dihapus.');
    }
}
