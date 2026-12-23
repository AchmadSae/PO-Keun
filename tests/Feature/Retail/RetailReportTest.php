<?php

namespace Tests\Feature\Retail;

use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Platform\Capabilities\TenantProfileAssigner;
use App\Domain\Retail\Catalog\Models\ProductAttribute;
use App\Domain\Retail\Catalog\Models\ProductVariant;
use App\Domain\Retail\Catalog\Services\ProductVariantService;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * P5-06 (#45): per-SKU/variant sales, margin and return report for Retail (depends on P5-01
 * variants and P5-04 exchange/return data). The whole page sits behind a dedicated capability
 * (retail.reports.view, default-enabled only for retail_store) so an F&B tenant never sees it.
 */
class RetailReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['dashboard-access', 'transactions-access', 'cashier-shifts-access', 'retail-reports-access'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }

    public function test_the_report_breaks_sales_margin_and_returns_down_per_variant(): void
    {
        app(TenantProfileAssigner::class)->assign(tenant(), 'retail_store');

        $product = $this->product();
        $variant = $this->variant($product, 'Merah', 'L', sellPrice: 50000, buyPrice: 30000, stock: 10);

        $cashier = $this->userWith(['transactions-access', 'cashier-shifts-access']);
        $this->openShift($cashier, Outlet::default());

        $this->actingAs($cashier)->post(route('transactions.addToCart'), [
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'qty' => 2,
        ])->assertRedirect();

        $checkout = $this->actingAs($cashier)->post(route('transactions.store'), [
            'customer_id' => null,
            'discount' => 0,
            'grand_total' => 100000,
            'cash' => 100000,
            'change' => 0,
        ]);

        $transaction = Transaction::latest('id')->first();
        $checkout->assertRedirect(route('transactions.print', $transaction->invoice));
        $detail = $transaction->details()->sole();

        $salesReturn = SalesReturn::create([
            'outlet_id' => $transaction->outlet_id,
            'code' => 'SR-RETAIL-REPORT-001',
            'transaction_id' => $transaction->id,
            'cashier_id' => $cashier->id,
            'status' => 'completed',
            'return_type' => 'refund_cash',
            'refund_amount' => 50000,
            'credited_amount' => 0,
            'total_return_amount' => 50000,
            'completed_at' => now(),
        ]);

        $salesReturn->items()->create([
            'transaction_detail_id' => $detail->id,
            'product_id' => $product->id,
            'qty_sold' => 2,
            'qty_returned_before' => 0,
            'qty_return' => 1,
            'unit_price' => 50000,
            'subtotal' => 50000,
            'return_reason' => 'Salah ukuran',
            'restock_to_inventory' => false,
        ]);

        $viewer = $this->userWith(['retail-reports-access']);

        $response = $this->actingAs($viewer)->get(route('reports.retail.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Reports/Retail')
            ->has('skuRows.data', 1)
            ->where('skuRows.data.0.product_variant_id', $variant->id)
            ->where('skuRows.data.0.sku', $variant->sku)
            ->where('skuRows.data.0.qty_sold', 2)
            ->where('skuRows.data.0.revenue_total', 100000)
            ->where('skuRows.data.0.profit_total', 40000)
            ->where('skuRows.data.0.qty_returned', 1)
            ->where('skuRows.data.0.return_value', 50000)
            ->where('skuRows.data.0.return_rate_percentage', 50)
            ->where('summary.returns_count', 1)
            ->where('summary.returned_qty', 1)
        );
    }

    public function test_the_report_is_denied_without_the_capability(): void
    {
        // Default test tenant profile is fnb; retail.reports.view is not enabled for it.
        $viewer = $this->userWith(['retail-reports-access']);

        $this->actingAs($viewer)->get(route('reports.retail.index'))->assertForbidden();
    }

    private function openShift(User $user, Outlet $outlet): CashierShift
    {
        return CashierShift::create([
            'user_id' => $user->id,
            'outlet_id' => $outlet->id,
            'opened_by' => $user->id,
            'opened_at' => now(),
            'opening_cash' => 100000,
            'expected_cash' => 100000,
            'status' => 'open',
        ]);
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'Retail'], ['description' => 'Kategori retail', 'image' => 'category.png']);
    }

    private function product(): Product
    {
        return Product::create([
            'category_id' => $this->category()->id,
            'image' => 'product.png',
            'barcode' => 'PARENT-'.Str::upper(Str::random(10)),
            'sku' => 'PARENT-'.Str::upper(Str::random(10)),
            'title' => 'Kaos Polos',
            'description' => 'Kaos dengan beberapa varian.',
            'buy_price' => 30000,
            'sell_price' => 50000,
            'stock' => 0,
        ]);
    }

    private function variant(Product $product, string $color, string $size, int $sellPrice, int $buyPrice, int $stock): ProductVariant
    {
        $colorAttribute = ProductAttribute::firstOrCreate(['name' => 'Warna']);
        $sizeAttribute = ProductAttribute::firstOrCreate(['name' => 'Ukuran']);

        $variant = app(ProductVariantService::class)->create($product, [
            'sku' => 'VAR-'.Str::upper(Str::random(10)),
            'barcode' => 'VARBC-'.Str::upper(Str::random(10)),
            'buy_price' => $buyPrice,
            'sell_price' => $sellPrice,
            'stock' => $stock,
            'attributes' => [
                ['product_attribute_id' => $colorAttribute->id, 'value' => $color],
                ['product_attribute_id' => $sizeAttribute->id, 'value' => $size],
            ],
        ]);

        return $variant->fresh(['values.attribute']);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(array_merge(['dashboard-access'], $permissions));

        return $user;
    }
}
