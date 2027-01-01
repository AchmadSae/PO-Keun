<?php

namespace App\Domain\Core\Inventory\Http\Controllers;

use App\Domain\Core\Inventory\Http\Requests\StoreStockOpnameItemRequest;
use App\Domain\Core\Inventory\Http\Requests\StoreStockOpnameRequest;
use App\Domain\Core\Inventory\Http\Requests\UpdateStockOpnameItemRequest;
use App\Domain\Core\Inventory\Http\Requests\UpdateStockOpnameRequest;
use App\Domain\Core\Inventory\Models\StockOpname;
use App\Domain\Core\Inventory\Models\StockOpnameItem;
use App\Domain\Core\Inventory\Services\InventoryProductSearch;
use App\Domain\Core\Inventory\Services\StockOpnameService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    public function __construct(
        private readonly StockOpnameService $stockOpnames,
        private readonly InventoryProductSearch $products
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->input('search'),
            'status' => $request->input('status'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
        ];

        $stockOpnames = StockOpname::query()
            ->with(['creator:id,name', 'finalizer:id,name'])
            ->filter($filters)
            ->withCount('items')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/StockOpnames/Index', [
            'stockOpnames' => $stockOpnames,
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Dashboard/StockOpnames/Create');
    }

    public function store(StoreStockOpnameRequest $request): RedirectResponse
    {
        $stockOpname = $this->stockOpnames->create($request->validated('notes'), $request->user()?->id);

        return to_route('stock-opnames.show', $stockOpname);
    }

    public function show(Request $request, StockOpname $stockOpname): Response
    {
        $stockOpname->load([
            'creator:id,name',
            'finalizer:id,name',
            'items.product.category:id,name',
        ]);

        $productFilters = [
            'search' => $request->input('product_search', ''),
        ];

        $selectedProductIds = $stockOpname->items->pluck('product_id');

        $availableProducts = blank($productFilters['search'])
            ? collect()
            : $this->products->query($stockOpname->outlet_id, $productFilters['search'])
                ->whereNotIn('id', $selectedProductIds)
                ->limit(20)
                ->get()
                ->each(fn ($product) => $product->setAttribute('stock', (int) $product->outlet_stock));

        return Inertia::render('Dashboard/StockOpnames/Show', [
            'stockOpname' => $stockOpname,
            'availableProducts' => $availableProducts,
            'productFilters' => $productFilters,
        ]);
    }

    public function update(UpdateStockOpnameRequest $request, StockOpname $stockOpname): RedirectResponse
    {
        $this->stockOpnames->update($stockOpname, $request->validated());

        return back()->with('success', 'Catatan stock opname berhasil diperbarui.');
    }

    public function storeItem(StoreStockOpnameItemRequest $request, StockOpname $stockOpname): RedirectResponse
    {
        $this->stockOpnames->addProduct($stockOpname, (int) $request->validated('product_id'));

        return back()->with('success', 'Produk berhasil ditambahkan ke stock opname.');
    }

    public function updateItem(
        UpdateStockOpnameItemRequest $request,
        StockOpname $stockOpname,
        StockOpnameItem $item
    ): RedirectResponse {
        $this->stockOpnames->countItem($stockOpname, $item, $request->physicalStock(), $request->validated('adjustment_reason'));

        return back()->with('success', 'Item stock opname berhasil diperbarui.');
    }

    public function finalize(Request $request, StockOpname $stockOpname): RedirectResponse
    {
        $this->stockOpnames->finalize($stockOpname, $request->user()?->id);

        return back()->with('success', 'Stock opname berhasil difinalisasi.');
    }
}
