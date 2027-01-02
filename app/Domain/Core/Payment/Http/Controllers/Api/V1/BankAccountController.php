<?php

namespace App\Domain\Core\Payment\Http\Controllers\Api\V1;

use App\Domain\Core\Payment\Http\Requests\BankAccountRequest;
use App\Domain\Core\Payment\Http\Resources\BankAccountResource;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Services\BankAccountService;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BankAccountController extends Controller
{
    public function __construct(private readonly BankAccountService $accounts) {}

    /** Daftar rekening bank, sesuai urutan tampil */
    public function index(Request $request): AnonymousResourceCollection
    {
        return Pagination::collection(BankAccount::query()->ordered()->orderBy('id'), $request, BankAccountResource::class);
    }

    /** Detail rekening bank */
    public function show(BankAccount $bankAccount): BankAccountResource
    {
        return new BankAccountResource($bankAccount);
    }

    /** Tambah rekening bank */
    public function store(BankAccountRequest $request): JsonResponse
    {
        $account = $this->accounts->create($request->validated(), $request->boolean('is_active', true), $request->file('logo'));

        return (new BankAccountResource($account))->response()->setStatusCode(201);
    }

    /** Ubah rekening bank */
    public function update(BankAccountRequest $request, BankAccount $bankAccount): BankAccountResource
    {
        return new BankAccountResource(
            $this->accounts->update($bankAccount, $request->validated(), $request->boolean('is_active', $bankAccount->is_active), $request->file('logo'))
        );
    }

    /** Hapus rekening bank */
    public function destroy(BankAccount $bankAccount): Response
    {
        $this->accounts->delete($bankAccount);

        return response()->noContent();
    }

    /** Aktifkan atau nonaktifkan rekening bank */
    public function toggle(BankAccount $bankAccount): BankAccountResource
    {
        return new BankAccountResource($this->accounts->toggle($bankAccount));
    }

    /** Atur urutan tampil rekening bank */
    public function reorder(Request $request): Response
    {
        $validated = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['integer', 'distinct', 'exists:bank_accounts,id'],
        ]);
        $this->accounts->reorder($validated['order']);

        return response()->noContent();
    }
}
