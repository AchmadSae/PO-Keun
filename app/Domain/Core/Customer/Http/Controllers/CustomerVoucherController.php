<?php

namespace App\Domain\Core\Customer\Http\Controllers;

use App\Domain\Core\Customer\Http\Requests\CustomerVoucherRequest;
use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\CustomerVoucherService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerVoucherController extends Controller
{
    public function __construct(
        private readonly CustomerVoucherService $vouchers
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'search' => $request->input('search'),
            'status' => $request->input('status'),
        ];

        $vouchers = CustomerVoucher::query()
            ->with(['customer:id,name,no_telp', 'creator:id,name'])
            ->filter($filters)
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Dashboard/CustomerVouchers/Index', [
            'vouchers' => $vouchers,
            'filters' => $filters,
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/CustomerVouchers/Create', [
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'no_telp', 'is_loyalty_member', 'loyalty_tier', 'loyalty_points']),
        ]);
    }

    public function store(CustomerVoucherRequest $request)
    {
        $this->vouchers->create($request->validated(), $request->user()?->id);

        return redirect()
            ->route('customer-vouchers.index')
            ->with('success', 'Voucher customer berhasil dibuat.');
    }

    public function edit(CustomerVoucher $customerVoucher)
    {
        return Inertia::render('Dashboard/CustomerVouchers/Edit', [
            'voucher' => $customerVoucher->load('customer:id,name,no_telp'),
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'no_telp', 'is_loyalty_member', 'loyalty_tier', 'loyalty_points']),
        ]);
    }

    public function update(CustomerVoucherRequest $request, CustomerVoucher $customerVoucher)
    {
        $this->vouchers->update($customerVoucher, $request->validated());

        return redirect()
            ->route('customer-vouchers.index')
            ->with('success', 'Voucher customer berhasil diperbarui.');
    }

    public function destroy(CustomerVoucher $customerVoucher)
    {
        $this->vouchers->delete($customerVoucher);

        return back()->with('success', 'Voucher customer berhasil dihapus.');
    }
}
