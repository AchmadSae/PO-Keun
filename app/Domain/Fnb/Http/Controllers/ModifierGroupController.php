<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Http\Requests\ModifierGroupRequest;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Services\ModifierGroupService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class ModifierGroupController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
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
        $group = $this->modifierGroupService->create($request->payload());

        $this->auditLogService->log(
            event: 'modifier_group.created',
            module: 'modifiers',
            auditable: $group,
            description: 'Grup modifier dibuat.',
            after: $this->modifierGroupService->auditPayload($group->fresh(['modifiers', 'products']))
        );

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
        $before = $this->modifierGroupService->auditPayload($modifierGroup->load(['modifiers', 'products']));

        $this->modifierGroupService->update($modifierGroup, $request->payload());

        $this->auditLogService->log(
            event: 'modifier_group.updated',
            module: 'modifiers',
            auditable: $modifierGroup,
            description: 'Grup modifier diperbarui.',
            before: $before,
            after: $this->modifierGroupService->auditPayload($modifierGroup->fresh(['modifiers', 'products']))
        );

        return redirect()->route('modifier-groups.index')->with('success', 'Grup modifier berhasil diperbarui.');
    }

    public function destroy(ModifierGroup $modifierGroup)
    {
        $before = $this->modifierGroupService->auditPayload($modifierGroup->load(['modifiers', 'products']));
        $modifierGroup->delete();

        $this->auditLogService->log(
            event: 'modifier_group.deleted',
            module: 'modifiers',
            auditable: $modifierGroup,
            description: 'Grup modifier dihapus.',
            before: $before
        );

        return back()->with('success', 'Grup modifier berhasil dihapus.');
    }
}
