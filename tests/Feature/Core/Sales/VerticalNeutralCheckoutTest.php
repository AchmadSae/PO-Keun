<?php

namespace Tests\Feature\Core\Sales;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Sales\Models\Cart;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ADR-0001 quality gate: Core POS checkout must not require F&B (table, kitchen) data.
 * A retail-style sale of a plain product, with no table and no session, must complete.
 */
class VerticalNeutralCheckoutTest extends TestCase
{
    public function test_plain_product_checkout_needs_no_table_or_kitchen_data(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        foreach (['transactions-access', 'cashier-shifts-access', 'cashier-shifts-open', 'cashier-shifts-close'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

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

        $product = Product::create([
            'category_id' => Category::create([
                'name' => 'Umum',
                'description' => 'Kategori gate',
                'image' => 'category.png',
            ])->id,
            'image' => 'product.png',
            'barcode' => 'BRCD-'.Str::upper(Str::random(10)),
            'title' => 'Produk Tanpa Meja',
            'description' => 'Tidak membutuhkan meja atau dapur.',
            'buy_price' => 10000,
            'sell_price' => 15000,
            'stock' => 5,
        ]);

        Cart::create([
            'cashier_id' => $cashier->id,
            'product_id' => $product->id,
            'qty' => 1,
            'price' => $product->sell_price,
        ]);

        $response = $this->actingAs($cashier)->post(route('transactions.store'), [
            'customer_id' => null,
            'discount' => 0,
            'grand_total' => $product->sell_price,
            'cash' => $product->sell_price,
            'change' => 0,
        ]);

        $transaction = Transaction::latest('id')->first();

        $this->assertNotNull($transaction, 'Checkout must create a transaction without table data.');
        $response->assertRedirect(route('transactions.print', $transaction->invoice));
        $this->assertSame(1, $transaction->details()->count());
        $this->assertSame($product->stock - 1, $product->fresh()->stock);

        // P3-03 (ADR-0005): a retail sale writes no vertical records; Core keeps its own neutral snapshot.
        $this->assertSame(0, DB::table('fnb_transaction_snapshots')->count());
        $this->assertSame(0, DB::table('fnb_order_queues')->count());
        $this->assertSame(app(CapabilityChecker::class)->profile(), $transaction->business_profile);
        $this->assertNotNull($transaction->business_profile);
        $this->assertSame('Produk Tanpa Meja', $transaction->details()->first()->product_title);
    }
}
