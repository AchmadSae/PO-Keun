<?php

namespace App\Domain\Core\Payment\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Payment\Models\BankAccount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The bank accounts customers transfer to, managed from the dashboard and /api/v1. */
class BankAccountService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data validated by BankAccountRequest */
    public function create(array $data, bool $active, ?UploadedFile $logo): BankAccount
    {
        $account = BankAccount::create([
            ...$this->attributes($data),
            'logo' => $logo?->store('bank-logos', 'public') ?: null,
            'is_active' => $active,
            'sort_order' => BankAccount::max('sort_order') + 1,
        ]);

        $this->record('bank_account.created', $account, 'Rekening bank ditambahkan.', null, $this->payload($account));

        return $account;
    }

    /** @param array<string, mixed> $data validated by BankAccountRequest */
    public function update(BankAccount $account, array $data, bool $active, ?UploadedFile $logo): BankAccount
    {
        $before = $this->payload($account);
        $changes = [...$this->attributes($data), 'is_active' => $active];

        if ($logo) {
            if ($account->logo) {
                Storage::disk('public')->delete($account->logo);
            }
            $changes['logo'] = $logo->store('bank-logos', 'public');
        }

        $account->update($changes);
        $this->record('bank_account.updated', $account, 'Rekening bank diperbarui.', $before, $this->payload($account));

        return $account;
    }

    public function toggle(BankAccount $account): BankAccount
    {
        $before = $this->payload($account);
        $account->update(['is_active' => ! $account->is_active]);
        $this->record('bank_account.toggled', $account, 'Status rekening bank '.($account->is_active ? 'diaktifkan' : 'dinonaktifkan').'.', $before, $this->payload($account));

        return $account;
    }

    public function delete(BankAccount $account): void
    {
        if (DB::table('transactions')->where('bank_account_id', $account->id)->exists()) {
            throw ValidationException::withMessages([
                'bank_account' => 'Rekening bank tidak bisa dihapus karena sudah digunakan di transaksi.',
            ]);
        }

        $before = $this->payload($account);
        if ($account->logo) {
            Storage::disk('public')->delete($account->logo);
        }
        $account->delete();
        $this->record('bank_account.deleted', $account, 'Rekening bank dihapus.', $before, null);
    }

    /** @param int[] $ids in the wanted order */
    public function reorder(array $ids): void
    {
        $before = $this->order();
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $index => $id) {
                BankAccount::whereKey($id)->update(['sort_order' => $index]);
            }
        });

        $this->record('bank_account.reordered', ['target_label' => 'Bank Accounts'], 'Urutan rekening bank diperbarui.', ['order' => $before], ['order' => $this->order()]);
    }

    private function attributes(array $data): array
    {
        return collect($data)->only(['bank_name', 'account_number', 'account_name'])->all();
    }

    private function order(): array
    {
        return BankAccount::ordered()->get()
            ->map(fn (BankAccount $account) => $account->only(['id', 'bank_name', 'sort_order']))
            ->all();
    }

    private function payload(BankAccount $account): array
    {
        return [
            'bank_name' => $account->bank_name,
            'account_number_masked' => $this->auditLogService->maskAccountNumber($account->account_number),
            'account_name' => $account->account_name,
            'is_active' => (bool) $account->is_active,
            'sort_order' => (int) $account->sort_order,
        ];
    }

    private function record(string $event, BankAccount|array $auditable, string $description, ?array $before, ?array $after): void
    {
        $this->auditLogService->log(event: $event, module: 'bank_accounts', auditable: $auditable, description: $description, before: $before, after: $after);
    }
}
