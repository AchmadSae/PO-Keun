<?php

namespace App\Domain\Core\Purchasing\Http\Controllers;

use App\Domain\Core\Purchasing\Http\Requests\StoreSupplierReturnRequest;
use App\Domain\Core\Purchasing\Models\SupplierReturn;
use App\Domain\Core\Purchasing\Services\PurchasingOptions;
use App\Domain\Core\Purchasing\Services\SupplierReturnService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupplierReturnController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly SupplierReturnService $supplierReturnService,
        private readonly PurchasingOptions $options
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'supplier' => $request->input('supplier'),
            'search' => $request->input('search'),
        ];

        $query = SupplierReturn::with([
            'supplier:id,name',
            'creator:id,name',
        ])->withCount('items as items_count')
            ->orderByDesc('created_at');

        $query->filter($filters);

        $returns = $query->paginate(10)->withQueryString();
        $suppliers = $this->options->suppliers()->get();

        return Inertia::render('Dashboard/SupplierReturns/Index', [
            'returns' => $returns,
            'filters' => $filters,
            'suppliers' => $suppliers,
        ]);
    }

    public function create(Request $request)
    {
        $suppliers = $this->options->suppliers()->get();

        $goodsReceivings = $request->input('supplier_id')
            ? $this->supplierReturnService->receivingsOf($request->integer('supplier_id'))
            : collect();

        $products = $this->options->products()->get();

        return Inertia::render('Dashboard/SupplierReturns/Create', [
            'suppliers' => $suppliers,
            'goodsReceivings' => $goodsReceivings,
            'products' => $products,
        ]);
    }

    public function store(StoreSupplierReturnRequest $request)
    {
        $return = $this->supplierReturnService->createReturn($request->validated(), $request->validated('items'), $request->user()->id);

        return redirect()
            ->route('supplier-returns.show', $return)
            ->with('success', 'Retur supplier berhasil dibuat.');
    }

    public function show(SupplierReturn $supplierReturn)
    {
        $supplierReturn->load([
            'supplier:id,name,phone,email,address',
            'goodsReceiving:id,document_number',
            'payable:id,total,paid,status,document_number',
            'items.product:id,title,sku',
            'items.goodsReceivingItem',
            'creator:id,name',
        ]);

        return Inertia::render('Dashboard/SupplierReturns/Show', [
            'return' => $supplierReturn,
        ]);
    }

    public function complete(SupplierReturn $supplierReturn)
    {
        return $this->orFlash(function () use ($supplierReturn) {
            $this->supplierReturnService->complete($supplierReturn);

            return redirect()
                ->route('supplier-returns.show', $supplierReturn)
                ->with('success', 'Retur supplier berhasil diselesaikan.');
        });
    }

    public function cancel(SupplierReturn $supplierReturn)
    {
        return $this->orFlash(function () use ($supplierReturn) {
            $this->supplierReturnService->cancel($supplierReturn);

            return redirect()
                ->route('supplier-returns.index')
                ->with('success', 'Retur supplier dibatalkan.');
        });
    }
}
