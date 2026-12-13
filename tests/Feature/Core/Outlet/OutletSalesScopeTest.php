<?php

namespace Tests\Feature\Core\Outlet;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Outlet\Http\Middleware\ResolveCurrentOutlet;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * P3-02 part 2 (ADR-0004): sales records (transactions, carts, returns, profits,
 * receivables) belong to an outlet, and users only see the outlet they work in.
 */
class OutletSalesScopeTest extends TestCase
{
    private Outlet $default;

    private Outlet $branch;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'transactions-access', 'sales-returns-access', 'sales-returns-create',
            'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->default = Outlet::default();
        $this->branch = Outlet::create(['code' => 'CABANG', 'name' => 'Cabang']);
    }

    public function test_checkout_records_the_sale_in_the_outlet_of_the_shift(): void
    {
        $cashier = $this->cashierAt($this->branch);
        $transaction = $this->checkout($cashier, $this->branch, payLater: true);

        $this->assertSame($this->branch->id, $transaction->outlet_id);
        $this->assertSame([$this->branch->id], Profit::withoutOutletScope()->where('transaction_id', $transaction->id)->pluck('outlet_id')->unique()->values()->all());
        $this->assertSame($this->branch->id, Receivable::withoutOutletScope()->where('transaction_id', $transaction->id)->value('outlet_id'));
        $this->assertSame(0, Cart::withoutOutletScope()->where('cashier_id', $cashier->id)->count());
    }

    public function test_a_user_of_another_outlet_cannot_see_or_print_the_sale(): void
    {
        $transaction = $this->checkout($this->cashierAt($this->branch), $this->branch);
        $other = $this->cashierAt($this->default, ['sales-returns-access', 'sales-returns-create']);

        $this->actingAs($other)->get(route('transactions.history'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('transactions.data', []));
        $this->actingAs($other)->get(route('transactions.print', $transaction->invoice))->assertNotFound();
        $this->actingAs($other)->get(route('sales-returns.create', $transaction))->assertNotFound();
    }

    public function test_super_admin_sees_the_outlet_they_switch_to(): void
    {
        $transaction = $this->checkout($this->cashierAt($this->branch), $this->branch);
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));

        // Tests share one session across requests; start the admin with a fresh one.
        $this->flushSession();
        $this->actingAs($admin)->get(route('transactions.print', $transaction->invoice))->assertNotFound();

        $this->actingAs($admin)->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('transactions.print', $transaction->invoice))
            ->assertOk();
    }

    public function test_a_return_belongs_to_the_outlet_of_the_original_sale(): void
    {
        $cashier = $this->cashierAt($this->branch, ['sales-returns-access', 'sales-returns-create']);
        $transaction = $this->checkout($cashier, $this->branch);
        $detail = $transaction->details()->first();

        $this->actingAs($cashier)->post(route('sales-returns.store', $transaction), [
            'return_type' => 'refund_cash',
            'items' => [[
                'transaction_detail_id' => $detail->id,
                'qty_return' => 1,
                'return_reason' => 'Rusak',
                'restock_to_inventory' => true,
            ]],
        ])->assertSessionHasNoErrors();

        $salesReturn = SalesReturn::withoutOutletScope()->where('transaction_id', $transaction->id)->sole();
        $this->assertSame($this->branch->id, $salesReturn->outlet_id);

        $other = $this->cashierAt($this->default, ['sales-returns-access']);
        $this->actingAs($other)->get(route('sales-returns.show', $salesReturn))->assertNotFound();
    }

    public function test_receivable_notifications_only_show_the_current_outlet(): void
    {
        $transaction = $this->checkout($this->cashierAt($this->branch), $this->branch, payLater: true);
        Receivable::withoutOutletScope()->where('transaction_id', $transaction->id)->update(['due_date' => now()->toDateString()]);

        $this->flushSession();
        $this->actingAs($this->cashierAt($this->default))->get(route('transactions.history'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('receivableNotifications', []));

        $this->flushSession();
        $this->actingAs($this->cashierAt($this->branch))->withSession([ResolveCurrentOutlet::SESSION_KEY => $this->branch->id])
            ->get(route('transactions.history'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('receivableNotifications', 1));
    }

    public function test_jobs_and_webhooks_without_an_outlet_context_see_every_outlet(): void
    {
        $this->checkout($this->cashierAt($this->branch), $this->branch);
        $this->checkout($this->cashierAt($this->default), $this->default);

        $this->assertSame(2, Transaction::query()->count());
        $this->assertEqualsCanonicalizing(
            [$this->branch->id, $this->default->id],
            Transaction::query()->pluck('outlet_id')->all()
        );
    }

    private function cashierAt(Outlet $outlet, array $extra = []): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close', ...$extra]);
        $outlet->users()->attach($user->id);

        return $user;
    }

    private function checkout(User $cashier, Outlet $outlet, bool $payLater = false): Transaction
    {
        CashierShift::create([
            'outlet_id' => $outlet->id,
            'user_id' => $cashier->id,
            'opened_by' => $cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
        $product = $this->product();
        Cart::create([
            'outlet_id' => $outlet->id,
            'cashier_id' => $cashier->id,
            'product_id' => $product->id,
            'qty' => 2,
            'price' => $product->sell_price * 2,
        ]);

        $payload = $payLater
            ? ['customer_id' => Customer::create(['name' => 'Pelanggan', 'no_telp' => 6281, 'address' => 'Jl. Uji'])->id, 'pay_later' => true, 'due_date' => now()->addWeek()->toDateString()]
            : ['cash' => 200000];

        $this->actingAs($cashier)->post(route('transactions.store'), [...$payload, 'discount' => 0])
            ->assertSessionHasNoErrors();

        return Transaction::withoutOutletScope()->where('cashier_id', $cashier->id)->latest('id')->firstOrFail();
    }

    private function product(): Product
    {
        $category = Category::create(['name' => 'Kat '.Str::random(4), 'description' => 'Uji', 'image' => 'c.png']);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'p.png',
            'barcode' => 'BR-'.Str::upper(Str::random(10)),
            'title' => 'Produk '.Str::random(4),
            'description' => 'Uji',
            'buy_price' => 40000,
            'sell_price' => 60000,
            'stock' => 50,
        ]);
    }
}
