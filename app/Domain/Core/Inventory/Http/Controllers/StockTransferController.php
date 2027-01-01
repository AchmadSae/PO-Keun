<?php

namespace App\Domain\Core\Inventory\Http\Controllers;

use App\Domain\Core\Inventory\Http\Requests\StoreStockTransferRequest;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Inventory\Services\InventoryProductSearch;
use App\Domain\Core\Inventory\Services\StockTransferService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function __construct(
        private readonly StockTransferService $stockTransferService,
        private readonly InventoryProductSearch $products,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function index(Request $request): Response
    {
        $outletId = $this->currentOutlet->idOrDefault();

        $filters = [
            'search' => $request->input('search'),
            'status' => $request->input('status'),
        ];

        $transfers = StockTransfer::query()
            ->involving($outletId)
            ->with(['fromOutlet:id,name', 'toOutlet:id,name'])
            ->withCount('items')
            ->filter($filters)
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/StockTransfers/Index', [
            'transfers' => $transfers,
            'filters' => $filters,
        ]);
    }

    public function create(Request $request): Response
    {
        $outletId = $this->currentOutlet->idOrDefault();
        $search = $request->input('product_search', '');

        $availableProducts = blank($search)
            ? collect()
            : $this->products->query($outletId, $search)
                ->limit(20)
                ->get()
                ->each(fn ($product) => $product->setAttribute('stock', (int) $product->outlet_stock));

        return Inertia::render('Dashboard/StockTransfers/Create', [
            'outlets' => $this->stockTransferService->destinations($outletId),
            'fromOutletName' => $this->stockTransferService->outletName($outletId),
            'availableProducts' => $availableProducts,
            'productFilters' => ['search' => $search],
        ]);
    }

    public function store(StoreStockTransferRequest $request): RedirectResponse
    {
        $transfer = $this->stockTransferService->create(
            fromOutletId: $this->currentOutlet->idOrDefault(),
            toOutletId: $request->integer('to_outlet_id'),
            items: $request->validated('items'),
            notes: $request->validated('notes'),
            userId: $request->user()->id,
        );

        return redirect()->route('stock-transfers.show', $transfer)->with('success', 'Transfer stok berhasil dibuat.');
    }

    public function show(StockTransfer $stockTransfer): Response
    {
        $stockTransfer->load([
            'items.product:id,title,sku,barcode',
            'fromOutlet:id,name',
            'toOutlet:id,name',
            'creator:id,name',
            'sender:id,name',
            'receiver:id,name',
            'canceller:id,name',
        ]);

        return Inertia::render('Dashboard/StockTransfers/Show', [
            'stockTransfer' => $stockTransfer,
        ]);
    }

    public function send(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->stockTransferService->assertAtSource($stockTransfer);

        $this->stockTransferService->send($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil dikirim.');
    }

    public function receive(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->stockTransferService->assertAtDestination($stockTransfer);

        $this->stockTransferService->receive($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil diterima.');
    }

    public function cancel(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->stockTransferService->assertAtSource($stockTransfer);

        $this->stockTransferService->cancel($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil dibatalkan.');
    }
}
