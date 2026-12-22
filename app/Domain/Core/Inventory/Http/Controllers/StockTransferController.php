<?php

namespace App\Domain\Core\Inventory\Http\Controllers;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Inventory\Models\StockTransfer;
use App\Domain\Core\Inventory\Services\StockTransferService;
use App\Domain\Core\Outlet\Models\Outlet;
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
            ->where(fn ($query) => $query->where('from_outlet_id', $outletId)->orWhere('to_outlet_id', $outletId))
            ->with(['fromOutlet:id,name', 'toOutlet:id,name'])
            ->withCount('items')
            ->when($filters['search'], fn ($query, $search) => $query->whereLike('code', '%'.$search.'%'))
            ->when($filters['status'], fn ($query, $status) => $query->where('status', $status))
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
            : Product::query()
                ->with('category:id,name')
                ->where(function ($builder) use ($search) {
                    $builder
                        ->whereLike('title', '%'.$search.'%')
                        ->orWhereLike('barcode', '%'.$search.'%')
                        ->orWhereLike('sku', '%'.$search.'%');
                })
                ->withOutletFigures($outletId)
                ->orderBy('title')
                ->limit(20)
                ->get()
                ->each(fn (Product $product) => $product->setAttribute('stock', (int) $product->outlet_stock));

        return Inertia::render('Dashboard/StockTransfers/Create', [
            'outlets' => Outlet::query()->active()->where('id', '!=', $outletId)->orderBy('name')->get(['id', 'name']),
            'fromOutletName' => $this->currentOutlet->outlet()?->name ?? Outlet::default()?->name,
            'availableProducts' => $availableProducts,
            'productFilters' => ['search' => $search],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'to_outlet_id' => ['required', 'integer', 'exists:outlets,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ]);

        $fromOutletId = $this->currentOutlet->idOrDefault();

        if ((int) $data['to_outlet_id'] === $fromOutletId) {
            return back()->withErrors(['to_outlet_id' => 'Outlet tujuan harus berbeda dari outlet asal.']);
        }

        if (! Outlet::query()->active()->whereKey($data['to_outlet_id'])->exists()) {
            return back()->withErrors(['to_outlet_id' => 'Outlet tujuan tidak aktif.']);
        }

        $transfer = $this->stockTransferService->create(
            fromOutletId: $fromOutletId,
            toOutletId: (int) $data['to_outlet_id'],
            items: $data['items'],
            notes: $data['notes'] ?? null,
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
        $this->assertOutlet($stockTransfer->from_outlet_id, 'Anda harus berada di outlet asal untuk mengirim transfer ini.');

        $this->stockTransferService->send($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil dikirim.');
    }

    public function receive(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->assertOutlet($stockTransfer->to_outlet_id, 'Anda harus berada di outlet tujuan untuk menerima transfer ini.');

        $this->stockTransferService->receive($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil diterima.');
    }

    public function cancel(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->assertOutlet($stockTransfer->from_outlet_id, 'Anda harus berada di outlet asal untuk membatalkan transfer ini.');

        $this->stockTransferService->cancel($stockTransfer, $request->user()->id);

        return back()->with('success', 'Transfer stok berhasil dibatalkan.');
    }

    private function assertOutlet(int $outletId, string $message): void
    {
        if ($this->currentOutlet->idOrDefault() !== $outletId) {
            abort(403, $message);
        }
    }
}
