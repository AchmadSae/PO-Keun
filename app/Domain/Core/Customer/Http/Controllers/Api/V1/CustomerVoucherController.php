<?php

namespace App\Domain\Core\Customer\Http\Controllers\Api\V1;

use App\Domain\Core\Customer\Http\Requests\CustomerVoucherRequest;
use App\Domain\Core\Customer\Http\Resources\CustomerVoucherResource;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use App\Domain\Core\Customer\Services\CustomerVoucherService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerVoucherController extends Controller
{
    public function __construct(private readonly CustomerVoucherService $vouchers) {}

    /** Daftar voucher pelanggan */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,scheduled,expired,used,inactive'],
        ]);

        return Pagination::collection(CustomerVoucher::query()->with('customer:id,name')->filter($filters)->latest()->orderByDesc('id'), $request, CustomerVoucherResource::class);
    }

    /** Detail voucher pelanggan */
    public function show(CustomerVoucher $customerVoucher): CustomerVoucherResource
    {
        return new CustomerVoucherResource($customerVoucher->load('customer:id,name'));
    }

    /** Buat voucher pelanggan */
    public function store(CustomerVoucherRequest $request): JsonResponse
    {
        $voucher = $this->vouchers->create($request->validated(), $request->user()->id);

        return (new CustomerVoucherResource($voucher->load('customer:id,name')))->response()->setStatusCode(201);
    }

    /** Ubah voucher pelanggan */
    public function update(CustomerVoucherRequest $request, CustomerVoucher $customerVoucher): CustomerVoucherResource
    {
        return new CustomerVoucherResource($this->vouchers->update($customerVoucher, $request->validated())->load('customer:id,name'));
    }

    /** Hapus voucher pelanggan */
    public function destroy(CustomerVoucher $customerVoucher): Response
    {
        $this->vouchers->delete($customerVoucher);

        return response()->noContent();
    }
}
