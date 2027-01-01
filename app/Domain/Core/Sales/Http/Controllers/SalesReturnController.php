<?php

namespace App\Domain\Core\Sales\Http\Controllers;

use App\Domain\Core\Sales\Http\Requests\StoreSalesReturnRequest;
use App\Domain\Core\Sales\Http\Requests\UpdateSalesReturnRequest;
use App\Domain\Core\Sales\Models\SalesReturn;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\SalesReturnDesk;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class SalesReturnController extends Controller
{
    public function __construct(private readonly SalesReturnDesk $salesReturns) {}

    public function index(Request $request): Response
    {
        $this->ensureSalesReturnTablesExist();

        $filters = [
            'code' => $request->input('code'),
            'invoice' => $request->input('invoice'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'return_type' => $request->input('return_type'),
        ];

        $salesReturns = $this->salesReturns->query($request->user(), $filters)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/SalesReturns/Index', [
            'salesReturns' => $salesReturns,
            'filters' => $filters,
        ]);
    }

    public function create(Request $request, Transaction $transaction): Response|RedirectResponse
    {
        $this->ensureSalesReturnTablesExist();

        $transaction = $this->salesReturns->transactionFor($request->user(), $transaction->id);

        if (! $this->salesReturns->hasReturnableItems($transaction)) {
            return to_route('transactions.history')->with('error', 'Seluruh item transaksi ini sudah habis diretur.');
        }

        return Inertia::render('Dashboard/SalesReturns/Create', [
            'transaction' => $this->salesReturns->presentTransaction($transaction),
            'canExchange' => $this->salesReturns->canExchange(),
            'exchangeProducts' => $this->salesReturns->searchExchangeProducts($request->input('exchange_product_search'), $transaction),
            'exchangeProductFilters' => ['search' => $request->input('exchange_product_search', '')],
        ]);
    }

    public function store(StoreSalesReturnRequest $request, Transaction $transaction): RedirectResponse
    {
        $this->ensureSalesReturnTablesExist();

        $salesReturn = $this->salesReturns->create($request->user(), $transaction, $request->validated());

        return to_route('sales-returns.show', $salesReturn)->with('success', 'Draft retur penjualan berhasil dibuat.');
    }

    public function show(Request $request, SalesReturn $salesReturn): Response
    {
        $this->ensureSalesReturnTablesExist();

        $salesReturn = $this->salesReturns->salesReturnFor($request->user(), $salesReturn->id);

        return Inertia::render('Dashboard/SalesReturns/Show', [
            'salesReturn' => $this->salesReturns->present($salesReturn),
            'transaction' => $this->salesReturns->presentTransaction($salesReturn->transaction, $salesReturn),
            'canExchange' => $this->salesReturns->canExchange(),
            'exchangeProducts' => $this->salesReturns->searchExchangeProducts($request->input('exchange_product_search'), $salesReturn->transaction),
            'exchangeProductFilters' => ['search' => $request->input('exchange_product_search', '')],
        ]);
    }

    public function update(UpdateSalesReturnRequest $request, SalesReturn $salesReturn): RedirectResponse
    {
        $this->ensureSalesReturnTablesExist();

        $this->salesReturns->update($request->user(), $salesReturn, $request->validated());

        return back()->with('success', 'Draft retur penjualan berhasil diperbarui.');
    }

    public function complete(Request $request, SalesReturn $salesReturn): RedirectResponse
    {
        $this->ensureSalesReturnTablesExist();

        $this->salesReturns->complete($request->user(), $salesReturn);

        return back()->with('success', 'Retur penjualan berhasil diselesaikan.');
    }

    private function ensureSalesReturnTablesExist(): void
    {
        if (! Schema::hasTable('sales_returns') || ! Schema::hasTable('sales_return_items')) {
            abort(503, 'Fitur retur penjualan belum siap. Jalankan migrasi database terlebih dahulu.');
        }
    }
}
