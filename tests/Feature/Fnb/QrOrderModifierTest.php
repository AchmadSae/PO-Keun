<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\Modifier;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TransactionDetailModifier;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * P4-02 (#35): modifier groups and add-ons, snapshotted on the order line. Only
 * `modifier_ids` is ever trusted at checkout; the price always comes from the catalog.
 */
class QrOrderModifierTest extends TestCase
{
    public function test_client_supplied_modifier_price_is_ignored_the_server_price_is_used(): void
    {
        [$product, , $modifiers] = $this->productWithGroup(
            'Kopi Susu', 18000,
            ['name' => 'Topping', 'min_select' => 0, 'max_select' => 2, 'is_required' => false],
            [['name' => 'Boba', 'price_delta' => 5000], ['name' => 'Jelly', 'price_delta' => 3000]]
        );

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [[
                'product_id' => $product->id,
                'qty' => 2,
                'modifier_ids' => [$modifiers[0]->id],
                // Not part of the contract: there is no price field to smuggle a modifier price through.
                'modifier_price_override' => 1,
            ]],
            'payment_method' => 'cash',
        ])->assertOk();

        $expected = (18000 + 5000) * 2;
        $checkout->assertJsonPath('data.grand_total', $expected);
    }

    public function test_required_group_not_selected_is_rejected_with_422(): void
    {
        [$product] = $this->productWithGroup(
            'Es Teh', 10000,
            ['name' => 'Level Gula', 'min_select' => 1, 'max_select' => 1, 'is_required' => true],
            [['name' => 'Normal', 'price_delta' => 0], ['name' => 'Tanpa Gula', 'price_delta' => 0]]
        );

        $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payment_method' => 'cash',
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_group_selection_over_max_select_is_rejected_with_422(): void
    {
        [$product, , $modifiers] = $this->productWithGroup(
            'Nasi Goreng', 22000,
            ['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => false],
            [['name' => 'Telur', 'price_delta' => 4000], ['name' => 'Ayam', 'price_delta' => 6000]]
        );

        $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$modifiers[0]->id, $modifiers[1]->id]]],
            'payment_method' => 'cash',
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_modifier_not_assigned_to_the_product_is_rejected(): void
    {
        [$productA] = $this->productWithGroup(
            'Americano', 15000,
            ['name' => 'Suhu', 'min_select' => 0, 'max_select' => 1, 'is_required' => false],
            [['name' => 'Panas', 'price_delta' => 0]]
        );
        [, , $modifiersB] = $this->productWithGroup(
            'Matcha', 20000,
            ['name' => 'Suhu Matcha', 'min_select' => 0, 'max_select' => 1, 'is_required' => false],
            [['name' => 'Dingin', 'price_delta' => 0]]
        );

        $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $productA->id, 'qty' => 1, 'modifier_ids' => [$modifiersB[0]->id]]],
            'payment_method' => 'cash',
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_snapshot_is_copied_and_survives_later_edits_to_the_modifier(): void
    {
        [$product, , $modifiers] = $this->productWithGroup(
            'Teh Tarik', 12000,
            ['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => false],
            [['name' => 'Boba', 'price_delta' => 5000]]
        );
        $modifier = $modifiers[0];

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$modifier->id]]],
            'payment_method' => 'cash',
        ])->assertOk();

        $transaction = Transaction::with('details')->where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $detailModifier = TransactionDetailModifier::where('transaction_detail_id', $transaction->details->first()->id)->sole();
        $this->assertSame('Boba', $detailModifier->modifier_name);
        $this->assertSame(5000, (int) $detailModifier->price_delta);

        $modifier->update(['name' => 'Boba Mahal', 'price_delta' => 99000]);

        $detailModifier->refresh();
        $this->assertSame('Boba', $detailModifier->modifier_name, 'The snapshot must not change after the modifier is edited.');
        $this->assertSame(5000, (int) $detailModifier->price_delta);
    }

    public function test_reconciliation_total_equals_sum_of_lines_plus_modifiers(): void
    {
        [$coffee, , $coffeeMods] = $this->productWithGroup(
            'Latte', 20000,
            ['name' => 'Topping', 'min_select' => 0, 'max_select' => 2, 'is_required' => false],
            [['name' => 'Boba', 'price_delta' => 5000], ['name' => 'Jelly', 'price_delta' => 3000]]
        );
        $plain = $this->product('Air Mineral', 5000);

        $checkout = $this->postJson(route('api.qr.checkout', ['session' => $this->openSession()]), [
            'items' => [
                ['product_id' => $coffee->id, 'qty' => 2, 'modifier_ids' => [$coffeeMods[0]->id, $coffeeMods[1]->id]],
                ['product_id' => $plain->id, 'qty' => 3],
            ],
            'payment_method' => 'cash',
        ])->assertOk();

        $transaction = Transaction::with('details')->where('invoice', $checkout->json('data.invoice'))->firstOrFail();
        $linesTotal = (int) $transaction->details->sum('price');
        $modifiersTotal = (int) TransactionDetailModifier::whereIn('transaction_detail_id', $transaction->details->pluck('id'))
            ->get()
            ->sum(fn (TransactionDetailModifier $m) => $m->price_delta * $m->qty);

        $this->assertSame($linesTotal + $modifiersTotal, (int) $transaction->grand_total);
        $this->assertSame((2 * 20000) + (3 * 5000), $linesTotal);
        $this->assertSame((5000 + 3000) * 2, $modifiersTotal);
    }

    /** Defense in depth: a profile without the modifier capability must not see modifier groups, even if it can reach the menu. */
    public function test_public_menu_hides_modifier_groups_when_the_capability_is_off(): void
    {
        [$product] = $this->productWithGroup(
            'Cappuccino', 21000,
            ['name' => 'Topping', 'min_select' => 0, 'max_select' => 1, 'is_required' => false],
            [['name' => 'Boba', 'price_delta' => 5000]]
        );

        $this->app->extend(CapabilityChecker::class, function (CapabilityChecker $inner) {
            return new class($inner) implements CapabilityChecker
            {
                public function __construct(private readonly CapabilityChecker $inner) {}

                public function allows(string $code): bool
                {
                    return $code === 'fnb.modifier.manage' ? false : $this->inner->allows($code);
                }

                public function all(): array
                {
                    return array_values(array_diff($this->inner->all(), ['fnb.modifier.manage']));
                }

                public function profile(): ?string
                {
                    return $this->inner->profile();
                }

                public function enabledProfiles(): array
                {
                    return $this->inner->enabledProfiles();
                }

                public function config(string $key, mixed $default = null): mixed
                {
                    return $this->inner->config($key, $default);
                }

                public function forget(): void
                {
                    $this->inner->forget();
                }
            };
        });

        $categories = $this->getJson(route('api.qr.menu', ['session' => $this->openSession()]))->assertOk()->json('data.categories');

        $menuProduct = collect($categories)->flatMap(fn ($category) => $category['products'])->firstWhere('id', $product->id);
        $this->assertSame([], $menuProduct['modifier_groups']);
    }

    /** @return array{0: Product, 1: ModifierGroup, 2: Collection<int, Modifier>} */
    private function productWithGroup(string $title, int $sellPrice, array $groupAttrs, array $modifierRows): array
    {
        $product = $this->product($title, $sellPrice);
        $group = ModifierGroup::create($groupAttrs);
        $modifiers = collect($modifierRows)->map(fn (array $row) => $group->modifiers()->create([...$row, 'is_active' => true]));
        $group->products()->attach($product->id);

        return [$product, $group, $modifiers];
    }

    private function openSession(): string
    {
        $table = Table::create([
            'name' => 'Meja '.Str::random(3), 'slug' => 'meja-'.Str::lower(Str::random(6)), 'qr_uuid' => (string) Str::uuid(),
            'capacity' => 4, 'location' => 'Indoor', 'status' => 'available',
        ]);

        return $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]))
            ->assertOk()
            ->json('data.session.session_uuid');
    }

    private function product(string $title, int $sellPrice): Product
    {
        $category = Category::firstOrCreate(['name' => 'Menu QR'], ['description' => 'Menu QR', 'image' => 'category.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'product.png',
            'barcode' => 'QR-'.Str::upper(Str::random(10)), 'sku' => 'QR-'.Str::upper(Str::random(10)),
            'title' => $title, 'description' => $title, 'buy_price' => (int) ($sellPrice * 0.6), 'sell_price' => $sellPrice, 'stock' => 50,
        ]);
    }
}
