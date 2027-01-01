<?php

namespace App\Domain\Core\Cashier\Services;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Core\Cashier\Models\CashierShift;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cashier shifts as a user works with them (moved from CashierShiftController, P7-06.3): which
 * shifts the user may open, the audited open and close, and the data both clients show.
 */
class CashierShiftDesk
{
    public function __construct(
        private readonly CashierShiftService $cashierShiftService,
        private readonly AuditLogService $auditLogService
    ) {}

    /** Shifts visible to $user, newest first. $filters: cashier_id, status, opened_from, opened_to. */
    public function query(User $user, array $filters): Builder
    {
        $query = CashierShift::query()
            ->with(['user:id,name', 'openedBy:id,name', 'closedBy:id,name'])
            ->when($filters['cashier_id'], fn (Builder $builder, $cashierId) => $builder->where('user_id', $cashierId))
            ->when($filters['status'], fn (Builder $builder, $status) => $builder->where('status', $status))
            ->when($filters['opened_from'], fn (Builder $builder, $date) => $builder->whereDate('opened_at', '>=', $date))
            ->when($filters['opened_to'], fn (Builder $builder, $date) => $builder->whereDate('opened_at', '<=', $date))
            ->latest('opened_at')
            ->latest('id');

        return $this->cashierShiftService->visibleToUser($query, $user);
    }

    public function open(User $cashier, int $openingCash, ?string $notes): CashierShift
    {
        $shift = $this->cashierShiftService->openShift(
            cashier: $cashier,
            actor: $cashier,
            openingCash: $openingCash,
            notes: $notes,
        );

        $this->auditLogService->log(
            event: 'cashier_shift.opened',
            module: 'cashier_shifts',
            auditable: $shift,
            description: 'Shift kasir dibuka.',
            after: $this->auditPayload($shift),
            meta: [
                'cashier_id' => $shift->user_id,
                'opened_by' => $shift->opened_by,
            ],
        );

        return $shift;
    }

    /**
     * Closes the user's own shift, or force-closes another cashier's. The latter needs the
     * permission and a recent password confirmation (423 without one).
     */
    public function close(User $user, CashierShift $cashierShift, int $actualCash, ?string $closeNotes, bool $passwordConfirmed, ?string $routeName): CashierShift
    {
        $cashierShift = $this->find($user, $cashierShift);
        $before = $this->auditPayload($cashierShift);
        $forceClose = $cashierShift->user_id !== $user->id;

        if ($forceClose && ! $this->canForceClose($user)) {
            abort(403);
        }

        if ($forceClose && ! $passwordConfirmed) {
            $this->auditLogService->log(
                event: 'security.privileged_action_challenged',
                module: 'security',
                auditable: $cashierShift,
                description: 'Force close shift memerlukan konfirmasi password ulang.',
                meta: [
                    'severity' => 'high',
                    'route' => $routeName,
                ],
            );

            throw new ApiException(423, 'password_confirmation_required', __('Konfirmasi password diperlukan untuk aksi ini.'));
        }

        $closedShift = $this->cashierShiftService->closeShift(
            shift: $cashierShift,
            actor: $user,
            actualCash: $actualCash,
            closeNotes: $closeNotes,
            forceClose: $forceClose,
        );

        $this->auditLogService->log(
            event: $forceClose ? 'cashier_shift.force_closed' : 'cashier_shift.closed',
            module: 'cashier_shifts',
            auditable: $closedShift,
            description: $forceClose ? 'Shift kasir ditutup paksa.' : 'Shift kasir ditutup.',
            before: $before,
            after: $this->auditPayload($closedShift),
            meta: [
                'cashier_id' => $closedShift->user_id,
                'closed_by' => $closedShift->closed_by,
            ],
        );

        return $closedShift;
    }

    public function canForceClose(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('cashier-shifts-force-close');
    }

    /** The shift with its people, or 404 when $user may not see it. */
    public function find(User $user, CashierShift $cashierShift): CashierShift
    {
        $query = CashierShift::query()
            ->with(['user:id,name', 'openedBy:id,name', 'closedBy:id,name'])
            ->whereKey($cashierShift->id);

        $query = $this->cashierShiftService->visibleToUser($query, $user);

        return $query->firstOrFail();
    }

    public function present(CashierShift $shift): array
    {
        $summary = $this->cashierShiftService->calculateSummary($shift);

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'opened_at' => optional($shift->opened_at)?->toISOString(),
            'closed_at' => optional($shift->closed_at)?->toISOString(),
            'opening_cash' => (int) $shift->opening_cash,
            'expected_cash' => $shift->isOpen() ? $summary['expected_cash'] : (int) $shift->expected_cash,
            'actual_cash' => $shift->actual_cash !== null ? (int) $shift->actual_cash : null,
            'cash_difference' => $shift->isOpen()
                ? null
                : ($shift->cash_difference !== null ? (int) $shift->cash_difference : null),
            'cash_sales_total' => $shift->isOpen() ? $summary['cash_sales_total'] : (int) $shift->cash_sales_total,
            'non_cash_sales_total' => $shift->isOpen() ? $summary['non_cash_sales_total'] : (int) $shift->non_cash_sales_total,
            'cash_refund_total' => $shift->isOpen() ? $summary['cash_refund_total'] : (int) $shift->cash_refund_total,
            'non_cash_refund_total' => $shift->isOpen() ? $summary['non_cash_refund_total'] : (int) $shift->non_cash_refund_total,
            'extra_payment_total' => $shift->isOpen() ? $summary['extra_payment_total'] : (int) $shift->extra_payment_total,
            'transactions_count' => $shift->isOpen() ? $summary['transactions_count'] : (int) $shift->transactions_count,
            'sales_returns_count' => $shift->isOpen() ? $summary['sales_returns_count'] : (int) $shift->sales_returns_count,
            'notes' => $shift->notes,
            'close_notes' => $shift->close_notes,
            'user' => $shift->user ? [
                'id' => $shift->user->id,
                'name' => $shift->user->name,
            ] : null,
            'opened_by' => $shift->openedBy ? [
                'id' => $shift->openedBy->id,
                'name' => $shift->openedBy->name,
            ] : null,
            'closed_by' => $shift->closedBy ? [
                'id' => $shift->closedBy->id,
                'name' => $shift->closedBy->name,
            ] : null,
        ];
    }

    private function auditPayload(CashierShift $shift): array
    {
        return [
            'status' => $shift->status,
            'opening_cash' => (int) $shift->opening_cash,
            'expected_cash' => (int) ($shift->expected_cash ?? $shift->opening_cash),
            'actual_cash' => $shift->actual_cash !== null ? (int) $shift->actual_cash : null,
            'cash_difference' => $shift->cash_difference !== null ? (int) $shift->cash_difference : null,
            'transactions_count' => (int) ($shift->transactions_count ?? 0),
            'sales_returns_count' => (int) ($shift->sales_returns_count ?? 0),
        ];
    }
}
