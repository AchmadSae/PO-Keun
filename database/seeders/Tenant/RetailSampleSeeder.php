<?php

namespace Database\Seeders\Tenant;

use App\Domain\Core\Catalog\Models\Category;
use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductOutletSetting;
use App\Domain\Core\Inventory\Models\StockMutation;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Sales\Models\Profit;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use App\Domain\Core\Sales\Services\SaleStockService;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sample data for a `retail_store` tenant (P2-03): SKU + EAN-13 barcodes, opening stock, a restock in the
 * stock ledger, and cash sales with their profit rows. Used by `tenant:create --profile=retail_store --sample`,
 * the tenant backup/restore check and the reconciliation tests.
 *
 * Deterministic and offline (no image downloads). Every stock movement is in the ledger, the way the app writes
 * it: opening stock as `product_create`, the restock as `goods_receiving`, sales through SaleStockService as
 * `sale` (P3-07). So the stock invariant is `stock = sum(stock_after - stock_before)`.
 */
class RetailSampleSeeder extends Seeder
{
    /** sku => [category, title, buy, sell, opening stock] */
    public const PRODUCTS = [
        'FSH-TS-001' => ['Fashion', 'Kaos Polos Katun Hitam M', 35000, 59000, 40],
        'FSH-TS-002' => ['Fashion', 'Kaos Polos Katun Putih L', 35000, 59000, 40],
        'FSH-KM-001' => ['Fashion', 'Kemeja Flanel Kotak L', 85000, 139000, 20],
        'FSH-CL-001' => ['Fashion', 'Celana Chino Krem 32', 110000, 179000, 15],
        'FSH-TP-001' => ['Fashion', 'Topi Baseball Navy', 25000, 45000, 30],
        'ELK-KB-001' => ['Elektronik', 'Kabel USB-C 1m', 12000, 25000, 60],
        'ELK-CH-001' => ['Elektronik', 'Charger 20W USB-C', 65000, 99000, 25],
        'ELK-PB-001' => ['Elektronik', 'Power Bank 10000mAh', 120000, 189000, 12],
        'ELK-EB-001' => ['Elektronik', 'Earbuds Bluetooth', 150000, 249000, 10],
        'ELK-BT-001' => ['Elektronik', 'Baterai AA isi 4', 15000, 24000, 80],
        'ATK-BK-001' => ['Alat Tulis', 'Buku Tulis 58 Lembar', 3000, 5000, 200],
        'ATK-PL-001' => ['Alat Tulis', 'Pulpen Gel Hitam', 2500, 4500, 300],
        'ATK-PS-001' => ['Alat Tulis', 'Pensil 2B', 1500, 3000, 250],
        'ATK-SP-001' => ['Alat Tulis', 'Spidol Whiteboard', 6000, 10000, 100],
        'ATK-MP-001' => ['Alat Tulis', 'Map Plastik Kancing', 2000, 4000, 150],
        'RMT-SB-001' => ['Rumah Tangga', 'Sabun Cuci Piring 800ml', 11000, 16000, 70],
        'RMT-TS-001' => ['Rumah Tangga', 'Tisu Gulung isi 4', 14000, 21000, 60],
        'RMT-SK-001' => ['Rumah Tangga', 'Sikat Gigi Medium', 5000, 9000, 90],
        'RMT-LP-001' => ['Rumah Tangga', 'Lampu LED 9W', 18000, 29000, 45],
        'RMT-GL-001' => ['Rumah Tangga', 'Gelas Kaca 250ml', 7000, 12000, 50],
    ];

    /** Restock written to the stock ledger: sku => qty in. */
    public const RESTOCK = ['ELK-EB-001' => 5, 'FSH-CL-001' => 10];

    /** Cash sales: [discount, [sku => qty]]. */
    public const SALES = [
        [0, ['FSH-TS-001' => 2, 'ATK-PL-001' => 5]],
        [10000, ['ELK-CH-001' => 1, 'ELK-KB-001' => 2]],
        [0, ['ATK-BK-001' => 10, 'ATK-PS-001' => 6, 'ATK-MP-001' => 4]],
        [25000, ['ELK-EB-001' => 1, 'ELK-PB-001' => 1]],
        [0, ['RMT-TS-001' => 3, 'RMT-SB-001' => 2, 'RMT-GL-001' => 6]],
        [5000, ['FSH-KM-001' => 1, 'FSH-CL-001' => 1, 'FSH-TP-001' => 2]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $cashier = User::where('email', 'cashier@gmail.com')->first() ?? User::query()->orderBy('id')->firstOrFail();

            foreach ([['PT Sandang Nusantara', '021-5550101'], ['CV Elektronika Jaya', '021-5550202'], ['UD Sumber ATK', '022-5550303']] as [$name, $phone]) {
                Supplier::create(['name' => $name, 'phone' => $phone, 'email' => null, 'address' => 'Indonesia']);
            }

            $categories = [];
            $products = [];
            $i = 0;
            foreach (self::PRODUCTS as $sku => [$category, $title, $buy, $sell, $stock]) {
                $categories[$category] ??= Category::create(['name' => $category, 'description' => 'Kategori '.$category, 'image' => 'category.png']);
                $products[$sku] = Product::create([
                    'category_id' => $categories[$category]->id,
                    'image' => 'product.png',
                    'barcode' => self::ean13('899'.str_pad((string) ++$i, 9, '0', STR_PAD_LEFT)),
                    'sku' => $sku,
                    'title' => $title,
                    'description' => $title,
                    'buy_price' => $buy,
                    'sell_price' => $sell,
                    'stock' => $stock,
                ]);
                StockMutation::create([
                    'product_id' => $products[$sku]->id, 'reference_type' => 'product_create', 'reference_id' => $products[$sku]->id,
                    'mutation_type' => 'in', 'qty' => $stock, 'stock_before' => 0, 'stock_after' => $stock,
                    'notes' => 'Initial stock saat produk dibuat.', 'created_by' => $cashier->id,
                ]);
            }

            foreach (self::RESTOCK as $sku => $qty) {
                $product = $products[$sku];
                StockMutation::create([
                    'product_id' => $product->id, 'reference_type' => 'goods_receiving', 'reference_id' => null,
                    'mutation_type' => 'in', 'qty' => $qty,
                    'stock_before' => $product->stock, 'stock_after' => $product->stock + $qty,
                    'notes' => 'Restock sample retail', 'created_by' => $cashier->id,
                ]);
                $product->increment('stock', $qty);
                // ADR-0004: the sample has one outlet (the default), which holds the stock.
                ProductOutletSetting::query()->where('product_id', $product->id)->increment('stock', $qty);
            }

            foreach (self::SALES as $n => [$discount, $lines]) {
                $subtotal = 0;
                $margin = 0;
                foreach ($lines as $sku => $qty) {
                    $subtotal += $products[$sku]->sell_price * $qty;
                    $margin += ($products[$sku]->sell_price - $products[$sku]->buy_price) * $qty;
                }
                $grandTotal = $subtotal - $discount;

                $transaction = Transaction::create([
                    'cashier_id' => $cashier->id,
                    'customer_id' => null,
                    'invoice' => sprintf('TRX-RTL-%04d', $n + 1),
                    'cash' => $grandTotal,
                    'change' => 0,
                    'discount' => $discount,
                    'shipping_cost' => 0,
                    'grand_total' => $grandTotal,
                    'payment_method' => 'cash',
                    'payment_status' => 'paid',
                ]);

                foreach ($lines as $sku => $qty) {
                    TransactionDetail::create([
                        'transaction_id' => $transaction->id,
                        'product_id' => $products[$sku]->id,
                        'qty' => $qty,
                        'price' => $products[$sku]->sell_price * $qty,
                    ]);
                }
                app(SaleStockService::class)->commit($transaction, $cashier->id);

                Profit::create(['transaction_id' => $transaction->id, 'total' => $margin - $discount]);
            }
        });
    }

    /** Append the EAN-13 check digit to a 12-digit body. */
    public static function ean13(string $body): string
    {
        $sum = 0;
        foreach (str_split($body) as $pos => $digit) {
            $sum += (int) $digit * ($pos % 2 === 0 ? 1 : 3);
        }

        return $body.((10 - $sum % 10) % 10);
    }
}
