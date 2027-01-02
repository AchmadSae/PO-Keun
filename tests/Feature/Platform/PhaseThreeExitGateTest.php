<?php

namespace Tests\Feature\Platform;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Jobs\CommitTransactionStockJob;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\Table;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Exit gate of [PHASE 3] (#12): daily POS runs on two tenants with no cross-read, and the
 * F&B and Retail profiles use the same core flow without a fork.
 *
 * Tenant gate-fnb (profile fnb) and gate-rtl (profile retail_store), each with a default
 * outlet and a branch. In each, a cashier at the branch runs one day through the same HTTP
 * routes: open shift, add to cart, checkout, return, outlet report, close shift. F&B adds a
 * QR order paid through the deferred stock job; Retail is refused QR ordering.
 * Not transactional: the test switches tenants.
 */
class PhaseThreeExitGateTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private const PERMISSIONS = [
        'transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close',
        'sales-returns-access', 'sales-returns-create', 'sales-returns-complete', 'reports-access',
    ];

    public function test_both_profiles_run_the_same_core_day_per_outlet_without_cross_reads(): void
    {
        $this->createBareTenant('gate-fnb', 'fnb');
        $this->createBareTenant('gate-rtl', 'retail_store');

        $fnb = $this->runCoreDay('gate-fnb', withQr: true);
        $retail = $this->runCoreDay('gate-rtl', withQr: false);

        // Same core flow, recorded under each tenant's profile.
        $this->assertSame('fnb', $fnb['profile']);
        $this->assertSame('retail_store', $retail['profile']);

        // No cross-read between tenants: neither database knows the other's sales.
        $this->actingInTenant('gate-fnb');
        $this->assertFalse(Transaction::withoutOutletScope()->where('invoice', $retail['invoice'])->exists());
        $this->actingInTenant('gate-rtl');
        $this->assertFalse(Transaction::withoutOutletScope()->where('invoice', $fnb['invoice'])->exists());
        $this->assertSame(0, DB::table('fnb_order_queues')->count(), 'Retail tenant has no F&B queue rows.');

        // No cross-read between outlets: a user of the default outlet sees none of the branch.
        foreach (['gate-fnb', 'gate-rtl'] as $slug) {
            $this->actingInTenant($slug);
            $viewer = $this->userAt(Outlet::default());
            $this->flushSession();
            $this->actingAs($viewer)->get(route('transactions.history'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('transactions.data', []));
            $this->actingAs($viewer)->get(route('reports.sales.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->where('summary.orders_count', 0));
        }

        // One checkout implementation for both profiles: Core, not a vertical module.
        $this->assertStringStartsWith('App\\Domain\\Core\\Sales\\', Route::getRoutes()->getByName('transactions.store')->getActionName());

        $this->actingOnCentral();
    }

    /** One business day at the branch of $slug through the dashboard routes. */
    private function runCoreDay(string $slug, bool $withQr): array
    {
        $this->actingInTenant($slug);
        foreach (self::PERMISSIONS as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $branch = Outlet::create(['code' => 'GATE-'.Str::upper(Str::random(4)), 'name' => 'Cabang Gate']);
        $product = $this->productStockedAt($branch, 20);
        $cashier = $this->userAt($branch);
        $session = [ResolveCurrentOutlet::SESSION_KEY => $branch->id];
        $this->flushSession();
        $as = fn () => $this->actingAs($cashier)->withSession($session);

        // Open shift at the branch.
        $as()->post(route('cashier-shifts.store'), ['opening_cash' => 100000])->assertSessionHasNoErrors();
        $shift = CashierShift::withoutOutletScope()->where('user_id', $cashier->id)->sole();
        $this->assertSame($branch->id, $shift->outlet_id);

        // Cart and checkout.
        $as()->post(route('transactions.addToCart'), ['product_id' => $product->id, 'qty' => 3, 'sell_price' => 20000])->assertSessionMissing('error');
        $as()->post(route('transactions.store'), ['cash' => 100000, 'discount' => 0])->assertSessionHasNoErrors();
        $sale = Transaction::withoutOutletScope()->where('cashier_id', $cashier->id)->sole();
        $this->assertSame([$branch->id, 'paid', 60000], [$sale->outlet_id, $sale->payment_status, (int) $sale->grand_total]);
        $this->assertSame(17, $product->fresh()->stockAt($branch->id));

        // QR ordering: F&B only, at a table of the branch, stock taken when paid.
        $table = Table::create([
            'outlet_id' => $branch->id, 'name' => 'Meja Gate', 'slug' => 'meja-'.Str::lower(Str::random(6)),
            'qr_uuid' => (string) Str::uuid(), 'capacity' => 2, 'location' => 'Indoor', 'status' => 'available',
        ]);
        $open = $this->getJson(route('api.qr.open', ['qr_uuid' => $table->qr_uuid]));
        if ($withQr) {
            $sessionUuid = $open->assertOk()->json('data.session.session_uuid');
            $invoice = $this->postJson(route('api.qr.checkout', ['session' => $sessionUuid]), [
                'items' => [['product_id' => $product->id, 'qty' => 2]], 'payment_method' => 'cash',
            ])->assertOk()->json('data.invoice');
            $qr = Transaction::withoutOutletScope()->where('invoice', $invoice)->sole();
            $this->assertSame($branch->id, $qr->outlet_id);
            // P7-07.3: the cashier's sale took number 1.
            $this->assertSame(2, FnbOrderQueue::withoutOutletScope()->where('transaction_id', $qr->id)->value('queue_number'));

            $qr->forceFill(['payment_status' => 'paid'])->save();
            CommitTransactionStockJob::dispatchSync($qr->fresh());
            $this->assertSame(15, $product->fresh()->stockAt($branch->id));
        } else {
            $open->assertNotFound();
        }

        // Return of one unit, refunded from the branch shift, restocked at the branch.
        $detail = $sale->details()->sole();
        $as()->post(route('sales-returns.store', $sale), [
            'return_type' => 'refund_cash',
            'items' => [['transaction_detail_id' => $detail->id, 'qty_return' => 1, 'return_reason' => 'Rusak', 'restock_to_inventory' => true]],
        ])->assertSessionHasNoErrors();
        $return = SalesReturn::withoutOutletScope()->where('transaction_id', $sale->id)->sole();
        $as()->post(route('sales-returns.complete', $return))->assertSessionHasNoErrors();
        $this->assertSame(['completed', $branch->id], [$return->fresh()->status, $return->outlet_id]);
        $this->assertSame($withQr ? 16 : 18, $product->fresh()->stockAt($branch->id));

        // Branch stock is explained by the branch ledger alone (opening + sale + QR + return).
        $ledger = (int) StockMutation::withoutOutletScope()->where('product_id', $product->id)->where('outlet_id', $branch->id)->sum(DB::raw('stock_after - stock_before'));
        $this->assertSame($product->fresh()->stockAt($branch->id), $ledger);

        // Outlet report = SQL total of the branch's completed sales.
        $expected = (int) DB::table('transactions')->where('outlet_id', $branch->id)->where('payment_status', 'paid')->sum('grand_total');
        $this->assertSame($withQr ? 60000 + 40000 : 60000, $expected);
        $as()->get(route('reports.sales.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('summary.revenue_total', $expected));

        // Close the shift.
        $as()->post(route('cashier-shifts.close', $shift), ['actual_cash' => 140000])->assertSessionHasNoErrors();
        $this->assertSame('closed', $shift->fresh()->status);

        return ['invoice' => $sale->invoice, 'profile' => $sale->business_profile];
    }

    /** A product stocked only at $outlet; products.stock stays the total over outlets. */
    private function productStockedAt(Outlet $outlet, int $qty): Product
    {
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Gate '.Str::random(4), 'description' => 'Gate', 'image' => 'c.png'])->id,
            'image' => 'p.png', 'barcode' => 'GT-'.Str::upper(Str::random(10)), 'sku' => 'GT-'.Str::upper(Str::random(6)),
            'title' => 'Produk Gate', 'description' => 'Gate', 'buy_price' => 12000, 'sell_price' => 20000, 'stock' => 0,
        ]);
        ProductOutletSetting::query()->create(['product_id' => $product->id, 'outlet_id' => $outlet->id, 'stock' => $qty, 'available' => true]);
        StockMutation::create([
            'outlet_id' => $outlet->id, 'product_id' => $product->id, 'reference_type' => 'product_create', 'reference_id' => $product->id,
            'mutation_type' => 'in', 'qty' => $qty, 'stock_before' => 0, 'stock_after' => $qty, 'notes' => 'Stok awal gate',
        ]);
        Product::query()->whereKey($product->id)->increment('stock', $qty);

        return $product;
    }

    private function userAt(Outlet $outlet): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(self::PERMISSIONS);
        $outlet->users()->attach($user->id);

        return $user;
    }
}
