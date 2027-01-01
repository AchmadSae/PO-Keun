<?php

namespace App\Domain\Core\Customer\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Customer\Models\CustomerVoucher;
use Illuminate\Support\Str;

/** Vouchers of one customer, with their audit trail. */
class CustomerVoucherService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /** @param array<string, mixed> $data validated by CustomerVoucherRequest */
    public function create(array $data, ?int $userId): CustomerVoucher
    {
        $voucher = CustomerVoucher::create([...$this->attributes($data), 'created_by' => $userId])->refresh();
        $this->log('created', 'Voucher customer dibuat.', $voucher, after: $this->auditPayload($voucher));

        return $voucher;
    }

    /** @param array<string, mixed> $data validated by CustomerVoucherRequest */
    public function update(CustomerVoucher $voucher, array $data): CustomerVoucher
    {
        $before = $this->auditPayload($voucher);
        $voucher->update($this->attributes($data, $voucher));
        $this->log('updated', 'Voucher customer diperbarui.', $voucher, $before, $this->auditPayload($voucher->refresh()));

        return $voucher;
    }

    public function delete(CustomerVoucher $voucher): void
    {
        $before = $this->auditPayload($voucher);
        $voucher->delete();
        $this->log('deleted', 'Voucher customer dihapus.', $voucher, $before);
    }

    private function attributes(array $data, ?CustomerVoucher $voucher = null): array
    {
        return [
            ...$data,
            'code' => ($data['code'] ?? null) ?: ($voucher?->code ?? $this->generateCode()),
            'is_active' => (bool) ($data['is_active'] ?? false),
            'minimum_order' => (int) ($data['minimum_order'] ?? 0),
        ];
    }

    private function log(string $action, string $description, CustomerVoucher $voucher, array $before = [], array $after = []): void
    {
        $this->auditLogService->log(
            event: "customer_voucher.{$action}",
            module: 'customer_vouchers',
            auditable: $voucher,
            description: $description,
            before: $before,
            after: $after,
        );
    }

    private function auditPayload(CustomerVoucher $voucher): array
    {
        return [
            'customer_id' => $voucher->customer_id,
            'code' => $voucher->code,
            'name' => $voucher->name,
            'discount_type' => $voucher->discount_type,
            'discount_value' => (float) $voucher->discount_value,
            'minimum_order' => (int) $voucher->minimum_order,
            'is_active' => (bool) $voucher->is_active,
            'is_used' => (bool) $voucher->is_used,
            'starts_at' => optional($voucher->starts_at)?->toIso8601String(),
            'expires_at' => optional($voucher->expires_at)?->toIso8601String(),
            'used_at' => optional($voucher->used_at)?->toIso8601String(),
        ];
    }

    private function generateCode(): string
    {
        do {
            $code = 'VCR-'.Str::upper(Str::random(8));
        } while (CustomerVoucher::query()->where('code', $code)->exists());

        return $code;
    }
}
