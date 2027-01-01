<?php

namespace Tests\Feature\Api\V1;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P7-06.3 (#146): cashier endpoints never reach another tenant's records. Switches tenants, so
 * dedicated tenants without a wrapping transaction (same reasoning as CheckoutValidationTest).
 */
class CashierApiTenantIsolationTest extends TestCase
{
    protected ?string $tenant = null;

    protected bool $transactional = false;

    public function test_records_of_another_tenant_cannot_be_read_or_changed(): void
    {
        $this->createBareTenant('cashier-api-b');
        $this->createBareTenant('cashier-api-a');

        // Ids that exist only in tenant B.
        $this->actingInTenant('cashier-api-b');
        $foreign = $this->sellAndFillCart(900000);

        $this->actingInTenant('cashier-api-a');
        $cashier = $this->cashier();
        auth()->forgetGuards();
        $this->actingAs($cashier);

        foreach ([
            ['get', "transactions/{$foreign['transaction']}"], ['get', "documents/transactions/{$foreign['invoice']}/invoice"],
            ['get', "cashier-shifts/{$foreign['shift']}"], ['get', "pos/products/lookup?code={$foreign['barcode']}"],
            ['delete', "cart/items/{$foreign['cart']}"],
        ] as [$method, $path]) {
            $this->json($method, "/api/v1/{$path}")->assertStatus(404)->assertJsonPath('code', 'not_found');
        }
        $this->post('/api/v1/cart/items', ['product_id' => $foreign['product'], 'qty' => 1])->assertStatus(422)->assertJsonPath('code', 'product_unavailable');
        $this->get('/api/v1/pos/products?search='.$foreign['barcode'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->get('/api/v1/transactions')->assertOk()->assertJsonPath('meta.total', 0);

        $this->actingInTenant('cashier-api-b');
        $this->assertTrue(Cart::whereKey($foreign['cart'])->exists());
        $this->assertTrue(CashierShift::findOrFail($foreign['shift'])->isOpen());
    }

    private function sellAndFillCart(int $baseId): array
    {
        $cashier = $this->cashier();
        $shift = CashierShift::where('user_id', $cashier->id)->firstOrFail();
        $category = Category::create(['name' => 'Kat '.Str::random(6), 'description' => 'Uji', 'image' => 'c.png']);
        $product = new Product([
            'category_id' => $category->id, 'image' => 'p.png', 'barcode' => 'ASING-'.Str::upper(Str::random(8)), 'sku' => 'S-'.Str::random(8),
            'title' => 'Produk asing', 'description' => 'Uji', 'buy_price' => 1, 'sell_price' => 10000, 'stock' => 20,
        ]);
        $product->forceFill(['id' => $baseId + Product::count()])->save();

        $this->actingAs($cashier)->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated();
        $sale = Transaction::findOrFail($this->post('/api/v1/transactions', ['cash' => 10000])->assertCreated()->json('data.id'));
        $cart = $this->post('/api/v1/cart/items', ['product_id' => $product->id, 'qty' => 1])->assertCreated()->json('data.items.0.id');

        // Move the ids out of the range tenant A can have.
        $saleId = $baseId + $sale->id;
        $cartId = $baseId + $cart;
        $shiftId = $baseId + $shift->id;
        CashierShift::create([...$shift->only(['outlet_id', 'user_id', 'opened_by', 'opened_at', 'opening_cash', 'expected_cash', 'status'])])
            ->forceFill(['id' => $shiftId])->save();
        Transaction::create([...$sale->only(['outlet_id', 'cashier_id', 'cash', 'change', 'discount', 'grand_total', 'payment_method', 'payment_status']), 'invoice' => $sale->invoice.'-B'])
            ->forceFill(['id' => $saleId])->save();
        Cart::whereKey($cart)->update(['id' => $cartId]);

        return ['transaction' => $saleId, 'invoice' => $sale->invoice, 'shift' => $shiftId, 'cart' => $cartId, 'product' => $product->id, 'barcode' => $product->barcode];
    }

    private function cashier(): User
    {
        foreach (['transactions-access', 'cashier-shifts-access'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $cashier = User::factory()->create()->givePermissionTo(['transactions-access', 'cashier-shifts-access']);
        CashierShift::create([
            'outlet_id' => Outlet::default()->id, 'user_id' => $cashier->id, 'opened_by' => $cashier->id, 'opened_at' => now(),
            'opening_cash' => 0, 'expected_cash' => 0, 'status' => 'open',
        ]);

        return $cashier;
    }
}
