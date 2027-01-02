<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\ModifierGroup;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Modifier group CRUD and the checkout-time selection check (P4-02). Modifiers are
 * replaced wholesale on every update (ADR-0005 pattern, as PricingRuleService does for
 * qty breaks): a transaction_detail_modifiers snapshot never changes because of it, since
 * it copies the name and price rather than keeping a live reference.
 */
class ModifierGroupService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function formPayload(): array
    {
        return [
            'products' => Product::orderBy('title')->get(['id', 'title']),
        ];
    }

    public function create(array $validated): ModifierGroup
    {
        $group = ModifierGroup::create($this->groupAttributes($validated));
        $this->syncModifiers($group, $validated['modifiers']);
        $this->syncProducts($group, $validated['product_ids'] ?? []);

        $this->audit('created', $group, 'Grup modifier dibuat.', after: $this->auditPayload($group->fresh(['modifiers', 'products'])));

        return $group;
    }

    public function update(ModifierGroup $group, array $validated): void
    {
        $before = $this->auditPayload($group->load(['modifiers', 'products']));
        $group->update($this->groupAttributes($validated));
        $this->syncModifiers($group, $validated['modifiers']);
        $this->syncProducts($group, $validated['product_ids'] ?? []);
        $this->audit('updated', $group, 'Grup modifier diperbarui.', $before, $this->auditPayload($group->fresh(['modifiers', 'products'])));
    }

    public function delete(ModifierGroup $group): void
    {
        $before = $this->auditPayload($group->load(['modifiers', 'products']));
        $group->delete();
        $this->audit('deleted', $group, 'Grup modifier dihapus.', $before);
    }

    public function auditPayload(ModifierGroup $group): array
    {
        return [
            'name' => $group->name,
            'min_select' => $group->min_select,
            'max_select' => $group->max_select,
            'is_required' => (bool) $group->is_required,
            'modifiers' => $group->modifiers->map->only(['id', 'name', 'price_delta', 'is_active'])->values()->all(),
            'product_ids' => $group->products->pluck('id')->values()->all(),
        ];
    }

    /** Modifier groups assigned to $product, each with its active modifiers, for the public menu (P4-01). */
    public function groupsForProduct(Product $product): Collection
    {
        return ModifierGroup::query()
            ->whereHas('products', fn ($query) => $query->where('products.id', $product->id))
            ->with(['modifiers' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->filter(fn (ModifierGroup $group) => $group->modifiers->isNotEmpty())
            ->values();
    }

    /**
     * Validates $modifierIds against $product's modifier groups (required group picked,
     * min/max respected) and returns the matched, active Modifier models. Only the ids are
     * ever trusted: any price the client sends for a modifier is ignored.
     *
     * @param  array<int, int|string>  $modifierIds
     * @return Collection<int, Modifier>
     */
    public function validateSelection(Product $product, array $modifierIds): Collection
    {
        $modifierIds = collect($modifierIds)->map(fn ($id) => (int) $id)->unique()->values();
        $groups = $this->groupsForProduct($product);

        $modifiersById = $groups->flatMap(
            fn (ModifierGroup $group) => $group->modifiers->each(
                fn (Modifier $modifier) => $modifier->setRelation('modifierGroup', $group)
            )
        )->keyBy('id');

        $unknown = $modifierIds->diff($modifiersById->keys());
        if ($unknown->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Modifier tidak tersedia untuk produk ini.']);
        }

        foreach ($groups as $group) {
            $selectedCount = $modifierIds->filter(fn ($id) => $group->modifiers->contains('id', $id))->count();
            $min = $group->is_required ? max(1, $group->min_select) : $group->min_select;

            if ($selectedCount < $min) {
                throw ValidationException::withMessages(['items' => "Grup \"{$group->name}\" wajib dipilih minimal {$min}."]);
            }

            if ($selectedCount > $group->max_select) {
                throw ValidationException::withMessages(['items' => "Grup \"{$group->name}\" maksimal {$group->max_select} pilihan."]);
            }
        }

        return $modifierIds->map(fn ($id) => $modifiersById->get($id))->values();
    }

    private function groupAttributes(array $validated): array
    {
        $isRequired = (bool) ($validated['is_required'] ?? false);

        return [
            'name' => $validated['name'],
            'min_select' => $isRequired ? max(1, (int) $validated['min_select']) : (int) $validated['min_select'],
            'max_select' => (int) $validated['max_select'],
            'is_required' => $isRequired,
        ];
    }

    private function syncModifiers(ModifierGroup $group, array $modifiers): void
    {
        $group->modifiers()->delete();
        foreach ($modifiers as $modifier) {
            $group->modifiers()->create([
                'name' => $modifier['name'],
                'price_delta' => (int) $modifier['price_delta'],
                'is_active' => (bool) ($modifier['is_active'] ?? true),
            ]);
        }
    }

    private function syncProducts(ModifierGroup $group, array $productIds): void
    {
        $group->products()->sync(array_values(array_unique(array_map('intval', $productIds))));
    }

    private function audit(string $event, ModifierGroup $group, string $description, ?array $before = null, ?array $after = null): void
    {
        $this->auditLogService->log(event: "modifier_group.{$event}", module: 'modifiers', auditable: $group, description: $description, before: $before, after: $after);
    }
}
