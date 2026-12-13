<?php

namespace Tests\Feature\Core\Outlet;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\GoodsReceiving;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Services\StockMutationService;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Purchasing\Models\PurchaseOrder;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P3-02 verification (ADR-0004): a user who works at outlet A does not see outlet B's
 * shifts, stock mutations, opnames, goods receivings or supplier returns, and gets 404 on
 * B's records. A super-admin sees B after switching to it. Sales records are covered by
 * OutletSalesScopeTest, stock and prices by OutletInventoryTest.
 */
class OutletScopeTest extends TestCase
{
    private const PERMISSIONS = [
        'cashier-shifts-access', 'stock-mutations-access', 'stock-opnames-access',
        'goods-receivings-access', 'supplier-returns-access',
        // supervisors see every shift (not only their own), so only the outlet filters them
        'cashier-shifts-force-close',
    ];

    private Outlet $default;

    private Outlet $branch;

    /** @var array<string, mixed> */
    private array $records;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->default = Outlet::default();
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
        $this->records = $this->recordsAt($this->branch);
    }

    public function test_a_user_of_another_outlet_sees_none_of_the_branch_records(): void
    {
        $user = $this->userAt($this->default);

        foreach ($this->indexPages() as $route => $prop) {
            $this->actingAs($user)->get(route($route))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where("{$prop}.data", []));
        }

        foreach ($this->showPages() as $route => $record) {
            $this->actingAs($user)->get(route($route, $record))->assertNotFound();
        }
    }

    public function test_a_user_of_the_branch_sees_its_records(): void
    {
        $user = $this->userAt($this->branch);
        $session = [ResolveCurrentOutlet::SESSION_KEY => $this->branch->id];

        foreach ($this->indexPages() as $route => $prop) {
            $this->actingAs($user)->withSession($session)->get(route($route))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->has("{$prop}.data", $route === 'stock-mutations.index' ? 2 : 1));
        }

        foreach ($this->showPages() as $route => $record) {
            $this->actingAs($user)->withSession($session)->get(route($route, $record))->assertOk();
        }
    }

    public function test_super_admin_sees_the_branch_after_switching_to_it(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

        $this->flushSession();
        $this->actingAs($admin)->get(route('stock-opnames.show', $this->records['stock-opnames.show']))->assertNotFound();

        $this->actingAs($admin)->post(route('outlets.switch'), ['outlet_id' => $this->branch->id])->assertSessionHasNoErrors();
        foreach ($this->showPages() as $route => $record) {
            $this->actingAs($admin)->get(route($route, $record))->assertOk();
        }
    }

    public function test_a_user_cannot_switch_to_an_outlet_they_are_not_assigned_to(): void
    {
        $user = $this->userAt($this->default);

        $this->actingAs($user)->post(route('outlets.switch'), ['outlet_id' => $this->branch->id])->assertForbidden();
        $this->actingAs($user)->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('stock-opnames.show', $this->records['stock-opnames.show']))
            ->assertNotFound();
    }

    /** @return array<string, string> route => paginated prop */
    private function indexPages(): array
    {
        return [
            'cashier-shifts.index' => 'shifts',
            'stock-mutations.index' => 'stockMutations',
            'stock-opnames.index' => 'stockOpnames',
            'goods-receivings.index' => 'receivings',
            'supplier-returns.index' => 'returns',
        ];
    }

    /** @return array<string, mixed> route => record */
    private function showPages(): array
    {
        return array_intersect_key($this->records, array_flip([
            'cashier-shifts.show', 'stock-opnames.show', 'goods-receivings.show', 'supplier-returns.show',
        ]));
    }

    /** One record of every outlet-scoped inventory/cashier kind at $outlet (2 stock mutations). */
    private function recordsAt(Outlet $outlet): array
    {
        $owner = User::factory()->create();
        $shift = CashierShift::create([
            'outlet_id' => $outlet->id, 'user_id' => $owner->id, 'opened_by' => $owner->id, 'opened_at' => now(),
            'opening_cash' => 100000, 'expected_cash' => 100000, 'status' => 'open',
        ]);
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);
        $product = Product::create([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(4), 'description' => 'Uji', 'buy_price' => 40000, 'sell_price' => 60000, 'stock' => 0,
        ]);
        $supplier = Supplier::create(['name' => 'Pemasok', 'phone' => '0811', 'address' => 'Jl. Uji']);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'document_number' => 'PO-'.Str::random(6), 'status' => 'ordered']);
        $receiving = GoodsReceiving::create(['outlet_id' => $outlet->id, 'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id, 'document_number' => 'GR-'.Str::random(6)]);
        $return = SupplierReturn::create(['outlet_id' => $outlet->id, 'supplier_id' => $supplier->id, 'goods_receiving_id' => $receiving->id, 'document_number' => 'SR-'.Str::random(6)]);
        $opname = StockOpname::create(['outlet_id' => $outlet->id, 'code' => 'SO-'.Str::random(6), 'status' => 'draft', 'created_by' => $owner->id]);

        $stock = app(StockMutationService::class);
        $stock->recordPurchaseInbound($product, $receiving, 5, null);
        $stock->recordSupplierReturnOut($product, $return, 1, null);
        $this->assertSame(2, StockMutation::withoutOutletScope()->where('outlet_id', $outlet->id)->count());

        return [
            'cashier-shifts.show' => $shift,
            'stock-opnames.show' => $opname,
            'goods-receivings.show' => $receiving,
            'supplier-returns.show' => $return,
        ];
    }

    private function userAt(Outlet $outlet): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(self::PERMISSIONS);
        $outlet->users()->attach($user->id);

        return $user;
    }
}
