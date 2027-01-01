<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\PayReceivableRequest;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Customer\Services\ReceivableService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReceivableController extends Controller
{
    use FlashesRefusals;

    public function __construct(
        private readonly ReceivableService $receivableService
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'customer' => $request->input('customer'),
            'invoice' => $request->input('invoice'),
            'due_from' => $request->input('due_from'),
            'due_to' => $request->input('due_to'),
        ];

        $query = Receivable::with('customer:id,name')
            ->withSum('payments as total_paid', 'amount')
            ->orderByDesc('created_at');

        $query->filter($filters);

        $receivables = $query->paginate(10)->withQueryString();
        $receivables->getCollection()->transform(function ($item) {
            $item->status = $item->statusNow();

            return $item;
        });

        return Inertia::render('Dashboard/Receivables/Index', [
            'receivables' => $receivables,
            'filters' => $filters,
        ]);
    }

    public function show(Receivable $receivable)
    {
        $receivable->load([
            'customer:id,name,no_telp',
            'transaction',
            'payments' => function ($query) {
                $query->orderByDesc('paid_at')->with(['bankAccount:id,bank_name,account_number,account_name,logo', 'user:id,name']);
            },
        ]);

        $bankAccounts = $this->receivableService->bankAccounts();

        return Inertia::render('Dashboard/Receivables/Show', [
            'receivable' => $receivable,
            'bankAccounts' => $bankAccounts,
        ]);
    }

    public function pay(PayReceivableRequest $request, Receivable $receivable)
    {
        return $this->orFlash(function () use ($request, $receivable) {
            $this->receivableService->pay($receivable, $request->validated(), $request->user()->id);

            return redirect()
                ->route('receivables.show', $receivable)
                ->with('success', 'Pembayaran piutang berhasil dicatat.');
        });
    }

    public function aging()
    {
        $summary = $this->receivableService->getAgingSummary();
        $topCustomers = $this->receivableService->getTopCustomersByReceivable(10);
        $collectionRate = $this->receivableService->getCollectionRate();

        return response()->json([
            'aging_summary' => $summary,
            'top_customers' => $topCustomers,
            'collection_rate' => $collectionRate,
        ]);
    }

    public function customerStatement(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
        ]);

        $data = $this->receivableService->getCustomerStatement($validated['customer_id']);

        return response()->json($data);
    }

    public function updateCollectionNotes(Request $request, Receivable $receivable)
    {
        $validated = $request->validate([
            'collection_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $receivable->update(['collection_notes' => $validated['collection_notes'] ?? null]);

        return back()->with('success', 'Catatan penagihan berhasil disimpan.');
    }
}
