<?php

namespace Tests\Feature\Fnb;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\PricingRule;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbCartLine;
use App\Domain\Fnb\Models\FnbCartOrder;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\ModifierGroup;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\ModifierGroupService;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** P7-07.2 (#153): an F&B cashier records modifiers, notes, order type and table like a QR order. */
class CashierModifierTest extends TestCase
{
    private const PERMISSIONS = ['transactions-access', 'sales-returns-access', 'sales-returns-create', 'sales-returns-complete'];

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->cashier = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->openShift(Outlet::default());
        $this->actingAs($this->cashier);
    }

    public function test_the_cashier_and_a_qr_order_reach_the_same_total(): void
    {
        $product = $this->product(18000);
        $group = $this->group($product, ['Boba' => 5000, 'Jelly' => 3000]);
        PricingRule::create([
            'name' => 'Promo 10%', 'is_active' => true, 'priority' => 10, 'target_type' => 'product', 'product_id' => $product->id,
            'customer_scope' => 'all', 'discount_type' => 'percentage', 'discount_value' => 10,
        ]);
        $items = [
            ['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$group['Boba'], $group['Jelly']]],
            ['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$group['Boba']]],
            ['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => []],
        ];

        $session = $this->getJson(route('api.qr.open', ['qr_uuid' => $this->table()->qr_uuid]))->assertOk()->json('data.session.session_uuid');
        $qr = $this->postJson(route('api.qr.checkout', ['session' => $session]), ['items' => $items, 'payment_method' => 'cash'])
            ->assertOk()->json('data.grand_total');

        foreach ($items as $item) {
            $this->addItem($item);
        }
        // The promo is on the product only: 4 × 16.200 + 2 × 8.000 + 5.000.
        $this->assertSame(85800, $qr);
        $this->post('/api/v1/cart/preview', [])->assertOk()
            ->assertJsonPath('data.summary.modifier_total', 21000)
            ->assertJsonPath('data.summary.grand_total', $qr);
        $sale = $this->checkout($qr)->assertJsonPath('data.grand_total', $qr)->json('data');

        $this->assertEqualsCanonicalizing([16000, 5000, 0], array_column($sale['items'], 'modifier_total'));
        $this->assertSame($qr, array_sum(array_column($sale['items'], 'line_total')) + array_sum(array_column($sale['items'], 'modifier_total')));
        // Cost is 1.000 a piece: the modifier price is part of the profit.
        $this->assertSame($qr - 4 * 1000, (int) Profit::where('transaction_id', $sale['id'])->sum('total'));
    }

    public function test_a_price_sent_by_the_client_is_ignored(): void
    {
        $product = $this->product(10000);
        $group = $this->group($product, ['Keju' => 4000]);

        $this->addItem([
            'product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$group['Keju']],
            'price' => 1, 'price_delta' => 1, 'modifiers' => [['id' => $group['Keju'], 'price_delta' => 1]],
        ])->assertJsonPath('data.summary.grand_total', 28000);
        $this->checkout(27999, 422);
        $this->checkout(28000)->assertJsonPath('data.grand_total', 28000);
    }

    public function test_a_missing_required_modifier_and_an_invalid_choice_are_refused(): void
    {
        $product = $this->product();
        $group = $this->group($product, ['Normal' => 0, 'Less' => 0], required: true);
        $other = $this->group($this->product(), ['Asing' => 1000]);

        foreach ([[], [$group['Normal'], $group['Less']], [$group['Normal'], $other['Asing']]] as $choice) {
            $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => $choice])
                ->assertStatus(422)->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['errors' => ['modifier_ids']]);
        }
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertStatus(422);
        $this->assertSame(0, Cart::count());

        // The group becomes required after the line was added: the checkout still refuses.
        $plain = $this->product(10000, 'Nasi Goreng');
        $this->addItem(['product_id' => $plain->id, 'qty' => 1]);
        $this->group($plain, ['Sedang' => 0], required: true);
        $this->assertStringContainsString('Nasi Goreng', $this->checkout(10000, 422)->json('errors.items.0'));
        $this->assertSame(0, Transaction::count());
    }

    public function test_the_dashboard_page_without_a_picker_can_still_sell_the_product(): void
    {
        $product = $this->product(10000);
        $this->group($product, ['Normal' => 0], required: true);

        $this->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 1])->assertSessionHas('success');
        $this->post(route('transactions.store'), ['cash' => 10000])->assertSessionHasNoErrors();
        $this->assertSame(10000, (int) Transaction::sole()->grand_total);
    }

    public function test_a_line_is_one_product_with_one_choice_and_note(): void
    {
        $product = $this->product();
        $group = $this->group($product, ['Boba' => 5000, 'Jelly' => 3000]);
        $both = [$group['Boba'], $group['Jelly']];

        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => $both]);
        $this->addItem(['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => array_reverse($both)])->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.qty', 3);
        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$group['Boba']]])->assertJsonCount(2, 'data.items');
        $this->addItem(['product_id' => $product->id, 'qty' => 1])->assertJsonCount(3, 'data.items');
        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'note' => 'Tanpa es'])->assertJsonCount(4, 'data.items')->assertJsonPath('data.items.0.note', 'Tanpa es');
        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'note' => '  Tanpa es '])->assertJsonCount(4, 'data.items')->assertJsonPath('data.items.0.qty', 2);

        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'note' => str_repeat('é', 200)]);
        $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1, 'note' => str_repeat('x', 201)])
            ->assertStatus(422)->assertJsonStructure(['errors' => ['note']]);
    }

    public function test_the_sale_keeps_modifiers_note_order_type_and_table(): void
    {
        $product = $this->product(15000);
        $group = $this->group($product, ['Boba' => 5000]);
        $table = $this->table();

        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $table->id])->assertOk()
            ->assertJsonPath('data.order', ['order_type' => 'dine_in', 'table' => ['id' => $table->id, 'name' => $table->name]]);
        $this->addItem(['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$group['Boba']], 'note' => 'Es sedikit']);
        $sale = $this->checkout(40000)->json('data');

        // Later changes to the catalog and the table do not change the sale.
        ModifierGroup::query()->delete();
        $name = $table->name;
        $table->update(['name' => 'Diganti']);
        foreach (["/api/v1/transactions/{$sale['id']}" => 'data', '/api/v1/transactions' => 'data.0'] as $url => $path) {
            $this->get($url)->assertOk()
                ->assertJsonPath("{$path}.items.0.modifiers", [['group_name' => 'Topping', 'name' => 'Boba', 'price_delta' => 5000]])
                ->assertJsonPath("{$path}.items.0.modifier_total", 10000)
                ->assertJsonPath("{$path}.items.0.note", 'Es sedikit')
                ->assertJsonPath("{$path}.order", ['order_type' => 'dine_in', 'table' => ['id' => $table->id, 'name' => $name]]);
        }
        foreach ($sale['documents'] as $document => $url) {
            if ($document !== 'share') {
                $this->get($url)->assertOk();
            }
        }
        $this->get('/api/v1/cart')->assertJsonPath('data.order', null)->assertJsonCount(0, 'data.items');
        $this->assertSame(0, FnbCartLine::count() + FnbCartOrder::count());
    }

    public function test_the_table_is_optional_and_only_for_dine_in(): void
    {
        $table = $this->table();
        $product = $this->product(10000);

        $this->put('/api/v1/cart/order', ['order_type' => 'takeaway', 'table_id' => $table->id])->assertStatus(422)->assertJsonStructure(['errors' => ['table_id']]);
        $this->put('/api/v1/cart/order', ['order_type' => 'delivery'])->assertStatus(422)->assertJsonStructure(['errors' => ['order_type']]);
        $this->put('/api/v1/cart/order', [])->assertStatus(422);
        $this->put('/api/v1/cart/order', ['order_type' => 'takeaway'])->assertOk()->assertJsonPath('data.order.order_type', 'takeaway');
        $this->put('/api/v1/cart/order', ['order_type' => null])->assertOk()->assertJsonPath('data.order', null);

        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in'])->assertOk()->assertJsonPath('data.order.table', null);
        $this->addItem(['product_id' => $product->id, 'qty' => 1]);
        $this->checkout(10000)->assertJsonPath('data.order', ['order_type' => 'dine_in', 'table' => null]);

        $this->addItem(['product_id' => $product->id, 'qty' => 1]);
        $this->checkout(10000)->assertJsonPath('data.order', null);
    }

    public function test_hold_and_resume_carry_everything(): void
    {
        $product = $this->product(10000);
        $group = $this->group($product, ['Keju' => 2000]);
        [$first, $second] = [$this->table(), $this->table()];

        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $first->id])->assertOk();
        $this->addItem(['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$group['Keju']], 'note' => 'Pedas']);
        $hold = $this->post('/api/v1/held-carts')->assertCreated()->json('data.hold_id');

        // The next customer starts clean, at another table, and the same product is a line of its own.
        $this->get('/api/v1/cart')->assertJsonPath('data.order', null);
        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $second->id])->assertOk();
        $this->get('/api/v1/held-carts')->assertOk()
            ->assertJsonPath('data.0.total', 24000)
            ->assertJsonPath('data.0.order.table.id', $first->id)
            ->assertJsonPath('data.0.items.0.note', 'Pedas');

        $this->post("/api/v1/held-carts/{$hold}/resume")->assertNoContent();
        $this->get('/api/v1/cart')->assertJsonPath('data.order.table.id', $first->id)
            ->assertJsonPath('data.items.0.modifiers.0.name', 'Keju')
            ->assertJsonPath('data.items.0.note', 'Pedas')
            ->assertJsonPath('data.summary.grand_total', 24000);

        $hold = $this->post('/api/v1/held-carts')->json('data.hold_id');
        $this->delete("/api/v1/held-carts/{$hold}")->assertNoContent();
        $this->assertSame(0, FnbCartLine::count() + FnbCartOrder::count());
    }

    public function test_a_modifier_repriced_while_on_hold_is_charged_at_the_new_price(): void
    {
        $product = $this->product(10000);
        $group = $this->group($product, ['Keju' => 2000]);
        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$group['Keju']]]);
        $hold = $this->post('/api/v1/held-carts')->json('data.hold_id');

        // Saved through the group form, which sends names and no ids.
        $this->saveGroup($group['group'], [['name' => 'Keju', 'price_delta' => 3500, 'is_active' => true]]);
        $this->post("/api/v1/held-carts/{$hold}/resume")->assertNoContent();

        $this->get('/api/v1/cart')->assertJsonPath('data.items.0.modifiers.0.available', true)->assertJsonPath('data.summary.grand_total', 13500);
        $this->checkout(13500)->assertJsonPath('data.items.0.modifiers.0.price_delta', 3500);
    }

    public function test_a_modifier_switched_off_or_deleted_while_on_hold_refuses_the_checkout(): void
    {
        $product = $this->product(10000, 'Kopi Susu');

        foreach ([[['name' => 'Keju', 'price_delta' => 2000, 'is_active' => false], ['name' => 'Lain', 'price_delta' => 0]], [['name' => 'Lain', 'price_delta' => 0]]] as $after) {
            $group = $this->group($product, ['Keju' => 2000]);
            $this->addItem(['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$group['Keju']]]);
            $hold = $this->post('/api/v1/held-carts')->json('data.hold_id');
            $this->saveGroup($group['group'], $after);
            $this->post("/api/v1/held-carts/{$hold}/resume")->assertNoContent();

            // The cart still opens, says which modifier it is, and the line can be removed.
            $line = $this->get('/api/v1/cart')->assertOk()->assertJsonPath('data.items.0.modifiers.0.name', 'Keju')
                ->assertJsonPath('data.items.0.modifiers.0.available', false)->json('data.items.0.id');
            $this->assertStringContainsString('Kopi Susu', $this->checkout(50000, 422)->json('errors.items.0'));
            $this->assertSame(0, Transaction::count());
            $this->delete("/api/v1/cart/items/{$line}")->assertNoContent();
            $group['group']->delete();
        }
    }

    public function test_a_table_of_another_outlet_or_switched_off_is_refused(): void
    {
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $foreign = $this->table($branch);
        $own = $this->table();

        foreach ([$foreign->id, 999999, $this->table(status: Table::STATUS_INACTIVE)->id] as $id) {
            $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $id])->assertStatus(422)->assertJsonPath('errors.table_id.0', 'Meja tidak tersedia di outlet ini.');
        }
        $this->assertSame([$own->id], array_column($this->get('/api/v1/pos/context')->assertOk()->json('data.tables'), 'id'));

        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $own->id])->assertOk();
        $this->addItem(['product_id' => $this->product(10000)->id, 'qty' => 1]);
        $own->update(['status' => Table::STATUS_INACTIVE]);
        $this->checkout(10000, 422)->assertJsonStructure(['errors' => ['table_id']]);
        $this->assertSame(0, Transaction::count());
    }

    public function test_orders_of_another_outlet_and_another_cashier_stay_out_of_reach(): void
    {
        $product = $this->product();
        $group = $this->group($product, ['Keju' => 2000]);
        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $this->table()->id])->assertOk();
        $this->addItem(['product_id' => $product->id, 'qty' => 1, 'modifier_ids' => [$group['Keju']], 'note' => 'Rahasia']);
        $hold = $this->post('/api/v1/held-carts')->json('data.hold_id');
        $this->put('/api/v1/cart/order', ['order_type' => 'takeaway'])->assertOk();
        $owner = $this->cashier;

        $this->cashier = User::factory()->create()->givePermissionTo(self::PERMISSIONS);
        $this->openShift(Outlet::default());
        $this->assertCartOutOfReach($hold);

        // The owner, now working at a branch.
        $this->cashier = $owner;
        $branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $branch->users()->attach($owner);
        CashierShift::where('user_id', $owner->id)->update(['status' => 'closed', 'closed_at' => now()]);
        $this->openShift($branch);
        $this->assertCartOutOfReach($hold);

        $this->assertSame(['dine_in', 'takeaway'], FnbCartOrder::withoutOutletScope()->where('cashier_id', $owner->id)->orderBy('order_type')->pluck('order_type')->all());
    }

    public function test_a_retail_store_neither_sees_nor_sends_fnb_data(): void
    {
        $product = $this->product(10000);
        $group = $this->group($product, ['Normal' => 1000], required: true);
        $table = $this->table();
        $this->get('/api/v1/pos/products?search='.$product->barcode)->assertJsonPath('data.0.modifier_groups.0.modifiers.0.id', $group['Normal']);
        $this->get('/api/v1/pos/products/lookup?code='.$product->barcode)->assertJsonPath('data.modifier_groups.0.is_required', true);

        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $this->get('/api/v1/pos/context')->assertOk()->assertJsonPath('data.tables', []);
        $this->get('/api/v1/pos/products?search='.$product->barcode)->assertOk()->assertJsonPath('data.0.modifier_groups', []);
        $this->get('/api/v1/pos/products/lookup?code='.$product->barcode)->assertOk()->assertJsonPath('data.modifier_groups', []);
        $this->put('/api/v1/cart/order', ['order_type' => 'dine_in', 'table_id' => $table->id])->assertStatus(403)->assertJsonPath('code', 'capability_unavailable');
        foreach ([['modifier_ids' => [$group['Normal']]], ['note' => 'Tanpa es']] as $extra) {
            $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1, ...$extra])->assertStatus(403)->assertJsonPath('code', 'capability_unavailable');
        }
        $this->assertSame(0, Cart::count());

        // A plain sale works, without the modifier rule of F&B.
        $this->addItem(['product_id' => $product->id, 'qty' => 1])->assertJsonPath('data.order', null)->assertJsonPath('data.items.0.modifiers', []);
        $this->checkout(10000)->assertJsonPath('data.order', null)->assertJsonPath('data.items.0.note', null);
        $this->assertSame(0, FnbTransactionSnapshot::count() + FnbCartLine::count());
    }

    public function test_a_return_refunds_the_modifiers_and_reverses_their_profit(): void
    {
        $product = $this->product(10000);
        $group = $this->group($product, ['Keju' => 2000]);
        $this->addItem(['product_id' => $product->id, 'qty' => 2, 'modifier_ids' => [$group['Keju']]]);
        $this->addItem(['product_id' => $product->id, 'qty' => 1]);
        $sale = $this->post('/api/v1/transactions', ['cash' => 100000, 'discount' => 3400])->assertCreated()->assertJsonPath('data.grand_total', 30600)->json('data');
        $line = collect($sale['items'])->firstWhere('modifier_total', 4000);
        $profit = fn () => (int) Profit::where('transaction_id', $sale['id'])->sum('total');
        $this->assertSame(30600 - 3000, $profit());

        $return = $this->post("/api/v1/transactions/{$sale['id']}/sales-returns", [
            'return_type' => 'refund_cash',
            'items' => [['transaction_detail_id' => $line['id'], 'qty_return' => 2, 'return_reason' => 'Salah', 'restock_to_inventory' => true]],
        ])->assertCreated()->assertJsonPath('data.refund_amount', 24000)->json('data.id');
        $this->post("/api/v1/sales-returns/{$return}/complete")->assertOk();

        // What is left is the other line: 10.000 less its 1.000 share of the discount and its cost.
        $this->assertSame(8000, $profit());
    }

    private function assertCartOutOfReach(string $hold): void
    {
        $this->actingAs($this->cashier);
        $this->get('/api/v1/cart')->assertOk()->assertJsonPath('data.order', null)->assertJsonCount(0, 'data.items');
        $this->get('/api/v1/held-carts')->assertOk()->assertJsonCount(0, 'data');
        $this->post("/api/v1/held-carts/{$hold}/resume")->assertNotFound();
        $this->delete("/api/v1/held-carts/{$hold}")->assertNotFound();
        $this->put('/api/v1/cart/order', ['order_type' => null])->assertOk();
    }

    private function addItem(array $item)
    {
        return $this->post('/api/v1/cart/items', $item)->assertCreated();
    }

    private function checkout(int $cash, int $status = 201)
    {
        return $this->post('/api/v1/transactions', ['cash' => $cash])->assertStatus($status);
    }

    private function openShift(Outlet $outlet): void
    {
        CashierShift::create([
            'outlet_id' => $outlet->id, 'user_id' => $this->cashier->id, 'opened_by' => $this->cashier->id, 'opened_at' => now(),
            'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
        ]);
    }

    private function product(int $price = 10000, ?string $title = null): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(6), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'B-'.Str::upper(Str::random(10)), 'sku' => 'S-'.Str::upper(Str::random(10)),
            'title' => $title ?? 'Produk '.Str::random(6), 'description' => 'Uji', 'buy_price' => 1000, 'sell_price' => $price, 'stock' => 50,
        ]);
    }

    /** @return array<string, mixed> the group under `group`, and the modifier id per name */
    private function group(Product $product, array $prices, bool $required = false): array
    {
        $group = ModifierGroup::create(['name' => 'Topping', 'min_select' => $required ? 1 : 0, 'max_select' => $required ? 1 : 2, 'is_required' => $required]);
        $group->products()->attach($product);
        $ids = ['group' => $group];
        foreach ($prices as $name => $price) {
            $ids[$name] = $group->modifiers()->create(['name' => $name, 'price_delta' => $price, 'is_active' => true])->id;
        }

        return $ids;
    }

    private function saveGroup(ModifierGroup $group, array $modifiers): void
    {
        app(ModifierGroupService::class)->update($group, [
            ...$group->only(['name', 'min_select', 'max_select', 'is_required']), 'modifiers' => $modifiers, 'product_ids' => $group->products()->pluck('products.id')->all(),
        ]);
    }

    private function table(?Outlet $outlet = null, string $status = Table::STATUS_AVAILABLE): Table
    {
        return Table::create([
            'outlet_id' => ($outlet ?? Outlet::default())->id, 'name' => 'Meja '.Str::random(5), 'slug' => 'meja-'.Str::lower(Str::random(8)),
            'qr_uuid' => (string) Str::uuid(), 'capacity' => 4, 'location' => 'Indoor', 'status' => $status,
        ]);
    }
}
