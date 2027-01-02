<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Shared\Capabilities\CapabilityChecker;

/**
 * Builds the public QR menu for a table session (P4-01): products available at the
 * table's outlet, with that outlet's price and stock, grouped by category. A product
 * with no stock at the outlet still shows, marked out of stock ("habis").
 *
 * Each product also carries its modifier groups (P4-02), but only when the tenant's
 * effective profile has the modifier capability — a `retail_store` profile never sees them.
 */
class QrMenuService
{
    public function __construct(
        private readonly ModifierGroupService $modifierGroupService,
        private readonly CapabilityChecker $capabilities
    ) {}

    /**
     * @return array<int, array{id: ?int, name: string, products: array}>
     *
     * @scramble-return list<array{id: int|null, name: string, products: list<array{
     *     id: int, title: string, description: string|null, image: string|null, price: int, stock: int, out_of_stock: bool,
     *     modifier_groups: list<array{
     *         id: int, name: string, min_select: int, max_select: int, is_required: bool,
     *         modifiers: list<array{id: int, name: string, price_delta: int}>,
     *     }>,
     * }>}>
     */
    public function forSession(TableSession $session): array
    {
        $outletId = $session->table->outlet_id;
        $showModifiers = $this->capabilities->allows('fnb.modifier.manage');

        $products = Product::query()
            ->select('id', 'title', 'description', 'image', 'sell_price', 'category_id')
            ->with('category:id,name')
            ->availableAt($outletId)
            ->withOutletFigures($outletId)
            ->orderBy('title')
            ->get();

        return $products
            ->groupBy('category_id')
            ->map(fn ($items) => [
                'id' => $items->first()->category?->id,
                'name' => $items->first()->category?->name ?? 'Lainnya',
                'products' => $items->map(fn (Product $product) => $this->present($product, $showModifiers))->values()->all(),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    private function present(Product $product, bool $showModifiers): array
    {
        $stock = (int) ($product->outlet_stock ?? 0);

        return [
            'id' => $product->id,
            'title' => $product->title,
            'description' => $product->description,
            'image' => $product->image,
            'price' => (int) ($product->outlet_sell_price ?? $product->sell_price),
            'stock' => $stock,
            'out_of_stock' => $stock <= 0,
            'modifier_groups' => $showModifiers ? $this->presentModifierGroups($product) : [],
        ];
    }

    private function presentModifierGroups(Product $product): array
    {
        return $this->modifierGroupService->groupsForProduct($product)
            ->map(fn (ModifierGroup $group) => [
                'id' => $group->id,
                'name' => $group->name,
                'min_select' => $group->min_select,
                'max_select' => $group->max_select,
                'is_required' => (bool) $group->is_required,
                'modifiers' => $group->modifiers->map(fn (Modifier $modifier) => [
                    'id' => $modifier->id,
                    'name' => $modifier->name,
                    'price_delta' => $modifier->price_delta,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
