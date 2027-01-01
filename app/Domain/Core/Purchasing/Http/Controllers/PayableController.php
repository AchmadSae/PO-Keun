<?php

namespace App\Domain\Core\Purchasing\Http\Controllers;

use App\Domain\Core\Purchasing\Http\Requests\PayPayableRequest;
use App\Domain\Core\Purchasing\Http\Requests\StorePayableRequest;
use App\Domain\Core\Purchasing\Models\Payable;
use App\Domain\Core\Purchasing\Models\Supplier;
use App\Domain\Core\Purchasing\Services\PayableService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PayableController extends Controller
{
    use FlashesRefusals;

    public function __construct(private readonly PayableService $payables) {}

    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'supplier' => $request->input('supplier'),
            'invoice' => $request->input('invoice'),
            'due_from' => $request->input('due_from'),
            'due_to' => $request->input('due_to'),
        ];

        $query = Payable::with('supplier:id,name')
            ->withSum('payments as total_paid', 'amount')
            ->orderByDesc('created_at');

        $query->filter($filters);

        $payables = $query->paginate(10)->withQueryString();
        $payables->getCollection()->transform(function ($item) {
            $item->status = $item->statusNow();

            return $item;
        });

        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);

        return Inertia::render('Dashboard/Payables/Index', [
            'payables' => $payables,
            'filters' => $filters,
            'suppliers' => $suppliers,
        ]);
    }

    public function store(StorePayableRequest $request)
    {
        $this->payables->create($request->validated());

        return redirect()
            ->route('payables.index')
            ->with('success', 'Hutang supplier berhasil dibuat.');
    }

    public function show(Payable $payable)
    {
        $payable->load([
            'supplier:id,name,phone,email,address',
            'purchaseOrder:id,document_number,status',
            'payments' => function ($query) {
                $query->orderByDesc('paid_at')->with(['bankAccount:id,bank_name,account_number,account_name,logo', 'user:id,name']);
            },
        ]);
        $bankAccounts = $this->payables->bankAccounts();

        return Inertia::render('Dashboard/Payables/Show', [
            'payable' => $payable,
            'bankAccounts' => $bankAccounts,
        ]);
    }

    public function supplierStatement(Request $request)
    {
        $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
        ]);

        $supplier = Supplier::findOrFail($request->input('supplier_id'));

        return response()->json(['supplier' => $supplier, ...$this->payables->statement($supplier)]);
    }

    public function pay(PayPayableRequest $request, Payable $payable)
    {
        return $this->orFlash(function () use ($request, $payable) {
            $this->payables->pay($payable, $request->validated(), $request->user()->id);

            return redirect()
                ->route('payables.show', $payable)
                ->with('success', 'Pembayaran hutang berhasil dicatat.');
        });
    }
}
