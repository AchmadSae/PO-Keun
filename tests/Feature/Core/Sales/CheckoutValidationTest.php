<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P6-10 (#111): a cash checkout with less cash than the total was recorded as paid, and
 * the checkout request was not validated at all.
 *
 * The isolation test switches tenants, so no wrapping transaction and dedicated tenants
 * (same reasoning as QueueDisplayCrossTenantTest); assertions count only this test's rows.
 */
class CheckoutValidationTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    private const SELL = 60000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createBareTenant('checkout-b');
        $this->createBareTenant('checkout-a');
        $this->actingInTenant('checkout-a');

        foreach (['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_cash_below_the_total_is_rejected_and_nothing_is_written(): void
    {
        [$cashier, $product, $cart] = $this->cashierWithCart(qty: 2);
        $before = Transaction::count();

        $this->actingAs($cashier)
            ->postJson(route('transactions.store'), ['cash' => 0, 'discount' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash');

        $this->actingAs($cashier)
            ->postJson(route('transactions.store'), ['cash' => self::SELL * 2 - 1, 'discount' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cash');

        $this->assertSame($before, Transaction::count());
        $this->assertSame(25, $product->fresh()->stock);
        $this->assertTrue(Cart::whereKey($cart->id)->exists());
    }

    public function test_the_pos_form_gets_the_error_on_the_cash_field(): void
    {
        [$cashier] = $this->cashierWithCart();

        $this->actingAs($cashier)
            ->from(route('transactions.index'))
            ->post(route('transactions.store'), ['cash' => 1000, 'discount' => 0])
            ->assertRedirect(route('transactions.index'))
            ->assertSessionHasErrors('cash');
    }

    public function test_exact_or_larger_cash_is_accepted_with_the_right_change(): void
    {
        [$cashier] = $this->cashierWithCart();

        $this->actingAs($cashier)->post(route('transactions.store'), ['cash' => self::SELL, 'discount' => 0])
            ->assertSessionHasNoErrors();
        $exact = Transaction::where('cashier_id', $cashier->id)->latest('id')->first();
        $this->assertSame('paid', $exact->payment_status);
        $this->assertSame(0, (int) $exact->change);

        $this->addToCart($cashier, $this->product());
        $this->actingAs($cashier)->post(route('transactions.store'), ['cash' => 100000, 'discount' => 0])
            ->assertSessionHasNoErrors();
        $larger = Transaction::where('cashier_id', $cashier->id)->latest('id')->first();
        $this->assertNotSame($exact->id, $larger->id);
        $this->assertSame(40000, (int) $larger->change);
    }

    public function test_a_discount_that_makes_the_total_zero_needs_no_cash(): void
    {
        [$cashier] = $this->cashierWithCart();

        $this->actingAs($cashier)->post(route('transactions.store'), ['cash' => 0, 'discount' => self::SELL])
            ->assertSessionHasNoErrors();

        $transaction = Transaction::where('cashier_id', $cashier->id)->latest('id')->first();
        $this->assertSame(0, (int) $transaction->grand_total);
        $this->assertSame('paid', $transaction->payment_status);
    }

    public function test_pay_later_is_not_bound_by_the_cash_rule(): void
    {
        [$cashier] = $this->cashierWithCart();
        $customer = $this->customer();

        $this->actingAs($cashier)->post(route('transactions.store'), [
            'cash' => 0,
            'discount' => 0,
            'pay_later' => true,
            'due_date' => now()->addDays(14)->toDateString(),
            'customer_id' => $customer->id,
        ])->assertSessionHasNoErrors();

        $transaction = Transaction::where('cashier_id', $cashier->id)->latest('id')->first();
        $this->assertSame('unpaid', $transaction->payment_status);
        $this->assertTrue(Receivable::where('transaction_id', $transaction->id)->exists());
    }

    public function test_invalid_input_is_rejected_before_anything_is_written(): void
    {
        [$cashier, $product] = $this->cashierWithCart();
        $before = Transaction::count();

        $cases = [
            'cash' => ['cash' => -1],
            'discount' => ['cash' => self::SELL, 'discount' => -5000],
            'shipping_cost' => ['cash' => self::SELL, 'shipping_cost' => 'gratis'],
            'redeem_points' => ['cash' => self::SELL, 'redeem_points' => 1.5],
            'customer_id' => ['cash' => self::SELL, 'customer_id' => 999999],
            'customer_voucher_id' => ['cash' => self::SELL, 'customer_voucher_id' => 999999],
            'bank_account_id' => ['cash' => self::SELL, 'bank_account_id' => 999999],
            'due_date' => ['cash' => self::SELL, 'pay_later' => true, 'due_date' => 'besok'],
            'payment_gateway' => ['cash' => self::SELL, 'payment_gateway' => 'bitcoin'],
        ];

        foreach ($cases as $field => $payload) {
            $this->actingAs($cashier)
                ->postJson(route('transactions.store'), $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->assertSame($before, Transaction::count());
        $this->assertSame(25, $product->fresh()->stock);
    }

    public function test_another_customers_voucher_gives_no_discount_so_the_cash_must_cover_the_full_total(): void
    {
        [$cashier] = $this->cashierWithCart();
        $buyer = $this->customer();
        $voucher = CustomerVoucher::create([
            'customer_id' => $this->customer()->id,
            'code' => 'VCR-'.Str::upper(Str::random(6)),
            'name' => 'Voucher pelanggan lain',
            'discount_type' => CustomerVoucher::TYPE_FIXED_AMOUNT,
            'discount_value' => 10000,
            'minimum_order' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($cashier)->postJson(route('transactions.store'), [
            'cash' => self::SELL - 10000,
            'discount' => 0,
            'customer_id' => $buyer->id,
            'customer_voucher_id' => $voucher->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('cash');
    }

    public function test_a_customer_of_another_tenant_is_rejected(): void
    {
        // An id that exists only in tenant B.
        $foreignId = (int) Customer::max('id') + 1000;
        $this->actingInTenant('checkout-b');
        $foreign = $this->customer();
        $foreign->forceFill(['id' => $foreignId])->save();

        $this->actingInTenant('checkout-a');
        $this->assertFalse(Customer::whereKey($foreignId)->exists());
        [$cashier] = $this->cashierWithCart();

        $this->actingAs($cashier)->postJson(route('transactions.store'), [
            'cash' => self::SELL,
            'customer_id' => $foreignId,
        ])->assertUnprocessable()->assertJsonValidationErrors('customer_id');

        $this->actingInTenant('checkout-b');
        $this->assertTrue(Customer::whereKey($foreignId)->exists());
    }

    /** @return array{0: User, 1: Product, 2: Cart} */
    private function cashierWithCart(int $qty = 1): array
    {
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close']);

        CashierShift::create([
            'user_id' => $cashier->id,
            'opened_by' => $cashier->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);

        $product = $this->product();

        return [$cashier, $product, $this->addToCart($cashier, $product, $qty)];
    }

    private function addToCart(User $cashier, Product $product, int $qty = 1): Cart
    {
        return Cart::create([
            'cashier_id' => $cashier->id,
            'product_id' => $product->id,
            'qty' => $qty,
            'price' => self::SELL * $qty,
        ]);
    }

    private function product(): Product
    {
        $category = Category::create([
            'name' => 'Kategori '.Str::random(6),
            'description' => 'Kategori pengujian',
            'image' => 'category.png',
        ]);

        return Product::create([
            'category_id' => $category->id,
            'image' => 'product.png',
            'barcode' => 'BRCD-'.Str::upper(Str::random(10)),
            'title' => 'Produk Uji '.Str::random(4),
            'description' => 'Deskripsi produk uji.',
            'buy_price' => 45000,
            'sell_price' => self::SELL,
            'stock' => 25,
        ]);
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'Pelanggan '.Str::random(6),
            'no_telp' => '0812'.random_int(100000, 999999),
            'address' => 'Jl. Pengujian',
        ]);
    }
}
