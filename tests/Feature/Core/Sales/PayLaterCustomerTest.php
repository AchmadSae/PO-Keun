<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** P6-15 (#122): pay-later without a customer created a receivable nobody can be billed for. */
class PayLaterCustomerTest extends TestCase
{
    private const SELL = 60000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_pay_later_without_a_customer_is_rejected_and_nothing_is_written(): void
    {
        [$cashier, $product, $cart] = $this->cashierWithCart(qty: 2);
        $before = [Transaction::count(), Receivable::count()];

        foreach ([true, 1, '1'] as $payLater) {
            foreach ([[], ['customer_id' => null]] as $customer) {
                $this->actingAs($cashier)->postJson(route('transactions.store'), [
                    'pay_later' => $payLater,
                    'due_date' => now()->addDays(14)->toDateString(),
                    ...$customer,
                ])->assertUnprocessable()->assertJsonValidationErrors(['customer_id' => 'Pelanggan wajib dipilih']);
            }
        }

        $this->assertSame($before, [Transaction::count(), Receivable::count()]);
        $this->assertSame(25, $product->fresh()->stock);
        $this->assertTrue(Cart::whereKey($cart->id)->exists());
    }

    public function test_cash_without_a_customer_is_still_accepted(): void
    {
        [$cashier] = $this->cashierWithCart();

        foreach ([['cash' => self::SELL], ['cash' => self::SELL, 'pay_later' => false]] as $i => $payload) {
            if ($i > 0) {
                $this->addToCart($cashier, $this->product());
            }

            $this->actingAs($cashier)->post(route('transactions.store'), $payload)->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Transaction::where('cashier_id', $cashier->id)->where('payment_status', 'paid')->count());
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
}
