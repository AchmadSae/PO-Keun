<?php

namespace App\Domain\Core\Payment\Http\Controllers;

use App\Domain\Core\Payment\Http\Requests\BankAccountRequest;
use App\Domain\Core\Payment\Models\BankAccount;
use App\Domain\Core\Payment\Services\BankAccountService;
use App\Http\Controllers\Concerns\FlashesRefusals;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BankAccountController extends Controller
{
    use FlashesRefusals;

    public function __construct(private readonly BankAccountService $accounts) {}

    public function index()
    {
        return Inertia::render('Dashboard/Settings/BankAccounts', [
            'bankAccounts' => BankAccount::ordered()->get(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Dashboard/Settings/BankAccountForm', ['bankAccount' => null]);
    }

    public function edit(BankAccount $bankAccount)
    {
        return Inertia::render('Dashboard/Settings/BankAccountForm', ['bankAccount' => $bankAccount]);
    }

    public function store(BankAccountRequest $request)
    {
        $this->accounts->create($request->validated(), $request->boolean('is_active'), $request->file('logo'));

        return $this->done('Rekening bank berhasil ditambahkan.');
    }

    public function update(BankAccountRequest $request, BankAccount $bankAccount)
    {
        $this->accounts->update($bankAccount, $request->validated(), $request->boolean('is_active'), $request->file('logo'));

        return $this->done('Rekening bank berhasil diupdate.');
    }

    public function destroy(BankAccount $bankAccount)
    {
        return $this->orFlash(function () use ($bankAccount) {
            $this->accounts->delete($bankAccount);

            return $this->done('Rekening bank berhasil dihapus.');
        });
    }

    public function toggleActive(BankAccount $bankAccount)
    {
        $this->accounts->toggle($bankAccount);

        return $this->done("Rekening {$bankAccount->bank_name} berhasil ".($bankAccount->is_active ? 'diaktifkan' : 'dinonaktifkan').'.');
    }

    public function updateOrder(Request $request)
    {
        $validated = $request->validate([
            'order' => ['required', 'array'],
            'order.*' => ['integer', 'exists:bank_accounts,id'],
        ]);
        $this->accounts->reorder($validated['order']);

        return response()->json(['success' => true]);
    }

    private function done(string $message)
    {
        return redirect()->route('settings.bank-accounts.index')->with('success', $message);
    }
}
