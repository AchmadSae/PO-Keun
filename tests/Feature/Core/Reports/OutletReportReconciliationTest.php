<?php

namespace Tests\Feature\Core\Reports;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SalesReturnService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P3-08 (ADR-0004): reports, the dashboard and receipts per outlet. A report counts the
 * completed sales of its outlet (paid, or pay-later with a receivable), and its totals match
 * the SQL totals of those transactions (docs/runbooks/reconciliation.md, invariant h).
 */
class OutletReportReconciliationTest extends TestCase
{
    private const PERMISSIONS = ['reports-access', 'profits-access', 'dashboard-access', 'transactions-access'];

    private Outlet $default;

    private Outlet $branch;

    private ?Product $product = null;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([...self::PERMISSIONS, 'sales-returns-access', 'sales-returns-complete', 'cashier-shifts-access'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->default = Outlet::default();
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang', 'address' => 'Jl. Cabang 1', 'phone' => '0222']);

        // Default outlet: two paid sales, one pending QR draft, one failed gateway order.
        $this->sale($this->default, 100000, profit: 30000);
        $this->sale($this->default, 50000, profit: 10000);
        $this->sale($this->default, 999000, profit: 999, status: 'pending', origin: 'qr');
        $this->sale($this->default, 777000, profit: 777, status: 'failed');
        // Branch: one paid sale and one pay-later sale (unpaid, with a receivable).
        $this->sale($this->branch, 70000, profit: 20000);
        $this->sale($this->branch, 40000, profit: 5000, status: 'unpaid', payLater: true);
    }

    public function test_the_sales_report_per_outlet_matches_the_sql_totals_of_its_completed_sales(): void
    {
        foreach ([$this->default, $this->branch] as $outlet) {
            $expected = $this->sqlTotals($outlet->id);

            $this->actingAs($this->userAt($outlet))->withSession([ResolveCurrentOutlet::SESSION_KEY => $outlet->id])
                ->get(route('reports.sales.index'))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('summary.orders_count', $expected['orders'])
                    ->where('summary.revenue_total', $expected['revenue'])
                    ->where('summary.profit_total', $expected['profit'])
                    ->has('transactions.data', $expected['orders']));
        }

        $this->assertSame(['orders' => 2, 'revenue' => 150000, 'profit' => 40000], $this->sqlTotals($this->default->id));
        $this->assertSame(['orders' => 2, 'revenue' => 110000, 'profit' => 25000], $this->sqlTotals($this->branch->id));
    }

    public function test_every_outlet_together_is_the_tenant_total_and_only_super_admin_may_ask_for_it(): void
    {
        $tenant = $this->sqlTotals(null);
        $this->assertSame(
            $tenant['revenue'],
            $this->sqlTotals($this->default->id)['revenue'] + $this->sqlTotals($this->branch->id)['revenue'],
        );

        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        $this->flushSession();
        $this->actingAs($admin)->get(route('reports.sales.index', ['outlet' => 'all']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.orders_count', $tenant['orders'])
                ->where('summary.revenue_total', $tenant['revenue'])
                ->where('summary.profit_total', $tenant['profit'])
                ->where('reportScope.can_see_all_outlets', true));

        // Anyone else asking for every outlet still gets their own outlet.
        $this->flushSession();
        $this->actingAs($this->userAt($this->branch))->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('reports.sales.index', ['outlet' => 'all']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.revenue_total', 110000)
                ->where('reportScope.can_see_all_outlets', false));
    }

    public function test_the_profit_report_and_dashboard_use_the_same_rule(): void
    {
        $user = $this->userAt($this->default);

        $this->actingAs($user)->get(route('reports.profits.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.orders_count', 2)
                ->where('summary.revenue_total', 150000)
                ->where('summary.profit_total', 40000));

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('totalTransactions', 2)
                ->where('totalRevenue', 150000)
                ->where('totalProfit', 40000));
    }

    public function test_pending_and_failed_orders_are_not_revenue(): void
    {
        $this->actingAs($this->userAt($this->default))->get(route('reports.insights.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.orders_count', 2)
                ->where('summary.revenue_total', 150000)
                ->where('summary.profit_total', 40000));
    }

    public function test_reports_filter_by_the_business_profile_recorded_at_checkout(): void
    {
        Transaction::withoutOutletScope()->where('outlet_id', $this->branch->id)->where('grand_total', 70000)->update(['business_profile' => 'retail_store']);

        $this->actingAs($this->userAt($this->branch))->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('reports.sales.index', ['business_profile' => 'retail_store']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('summary.orders_count', 1)
                ->where('summary.revenue_total', 70000));
    }

    public function test_the_receipt_shows_the_outlet_of_the_sale(): void
    {
        $transaction = Transaction::withoutOutletScope()->where('outlet_id', $this->branch->id)->where('grand_total', 70000)->sole();

        $this->actingAs($this->userAt($this->branch))->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('transactions.print', $transaction->invoice))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('transaction.outlet.name', 'Cabang')
                ->where('transaction.outlet.address', 'Jl. Cabang 1')
                ->where('transaction.outlet.phone', '0222'));
    }

    public function test_a_return_must_be_completed_from_a_shift_at_the_outlet_of_the_sale(): void
    {
        $transaction = Transaction::withoutOutletScope()->where('outlet_id', $this->default->id)->where('grand_total', 100000)->sole();
        $salesReturn = SalesReturn::create([
            'outlet_id' => $this->default->id, 'code' => 'SR-'.Str::random(6), 'transaction_id' => $transaction->id,
            'cashier_id' => $transaction->cashier_id, 'status' => 'draft', 'return_type' => 'refund_cash',
            'refund_amount' => 0, 'credited_amount' => 0, 'total_return_amount' => 0,
        ]);
        $cashier = $this->userAt($this->branch, ['sales-returns-access', 'sales-returns-complete', 'cashier-shifts-access']);
        CashierShift::create([
            'outlet_id' => $this->branch->id, 'user_id' => $cashier->id, 'opened_by' => $cashier->id, 'opened_at' => now(),
            'opening_cash' => 100000, 'expected_cash' => 100000, 'status' => 'open',
        ]);

        // Through the dashboard the return of another outlet is not even found.
        $this->actingAs($cashier)->post(route('sales-returns.complete', $salesReturn))->assertNotFound();

        // The service refuses it too (jobs, other callers).
        try {
            app(SalesReturnService::class)->complete($salesReturn, $cashier->id);
            $this->fail('A return of outlet A was completed from a shift at outlet B.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('sales_return', $exception->errors());
        }
        $this->assertSame('draft', $salesReturn->fresh()->status);
    }

    /** Totals of completed sales by SQL (reconciliation invariant h); null outlet = tenant. */
    private function sqlTotals(?int $outletId): array
    {
        $where = 't.payment_status = \'paid\' OR EXISTS (SELECT 1 FROM receivables r WHERE r.transaction_id = t.id)';
        $outlet = $outletId === null ? '' : ' AND t.outlet_id = '.(int) $outletId;
        $row = DB::selectOne("SELECT count(*) AS orders, COALESCE(sum(t.grand_total), 0) AS revenue,
                                     COALESCE((SELECT sum(p.total) FROM profits p JOIN transactions t2 ON t2.id = p.transaction_id
                                               WHERE (t2.payment_status = 'paid' OR EXISTS (SELECT 1 FROM receivables r WHERE r.transaction_id = t2.id))
                                               ".($outletId === null ? '' : ' AND t2.outlet_id = '.(int) $outletId).'), 0) AS profit
                              FROM transactions t WHERE ('.$where.')'.$outlet);

        return ['orders' => (int) $row->orders, 'revenue' => (int) $row->revenue, 'profit' => (int) $row->profit];
    }

    private function sale(Outlet $outlet, int $total, int $profit, string $status = 'paid', string $origin = 'pos', bool $payLater = false): Transaction
    {
        $product = $this->product ??= Product::create([
            'category_id' => Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png'])->id,
            'image' => 'p.png', 'barcode' => 'BR-'.Str::upper(Str::random(10)), 'title' => 'Produk', 'description' => 'Uji',
            'buy_price' => 1000, 'sell_price' => 2000, 'stock' => 0,
        ]);
        $cashier = User::factory()->create();

        $transaction = new Transaction;
        $transaction->forceFill([
            'outlet_id' => $outlet->id, 'cashier_id' => $cashier->id, 'invoice' => 'TRX-'.Str::upper(Str::random(8)),
            'cash' => $total, 'change' => 0, 'discount' => 0, 'shipping_cost' => 0, 'grand_total' => $total,
            'payment_method' => $status === 'paid' && ! $payLater ? 'cash' : 'midtrans', 'payment_status' => $status,
            'origin' => $origin, 'stock_committed' => true,
        ])->save();
        $transaction->details()->create(['product_id' => $product->id, 'qty' => 1, 'price' => $total]);
        Profit::create(['outlet_id' => $outlet->id, 'transaction_id' => $transaction->id, 'total' => $profit]);

        if ($payLater) {
            Receivable::create([
                'outlet_id' => $outlet->id, 'customer_id' => Customer::create(['name' => 'Pelanggan', 'no_telp' => 6281, 'address' => 'Jl. Uji'])->id,
                'transaction_id' => $transaction->id, 'invoice' => $transaction->invoice, 'total' => $total, 'paid' => 0,
                'due_date' => now()->addWeek()->toDateString(), 'status' => 'unpaid',
            ]);
        }

        return $transaction;
    }

    private function userAt(Outlet $outlet, array $extra = []): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo([...self::PERMISSIONS, ...$extra]);
        $outlet->users()->attach($user->id);

        return $user;
    }
}
