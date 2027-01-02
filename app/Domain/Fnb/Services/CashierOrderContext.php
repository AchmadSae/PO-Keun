<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Fnb\Models\FnbCartOrder;
use App\Domain\Fnb\Models\FnbTransactionSnapshot;
use App\Domain\Fnb\Models\Table;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Domain\Shared\Sales\OrderContext;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/** Order type and table of the cashier's cart and sale (P7-07.2). */
class CashierOrderContext implements OrderContext
{
    private const CAPABILITY = 'fnb.table.manage';

    public function __construct(
        private readonly CapabilityChecker $capabilities,
        private readonly CurrentOutlet $currentOutlet,
        private readonly OrderQueueService $orderQueue
    ) {}

    public function tables(): array
    {
        if (! $this->available()) {
            return [];
        }

        return Table::query()
            ->where('outlet_id', $this->currentOutlet->idOrDefault())
            ->where('status', '!=', Table::STATUS_INACTIVE)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Table $table) => $table->only(['id', 'name', 'capacity', 'location']))
            ->all();
    }

    public function current(int $cashierId): ?array
    {
        $order = $this->available() ? $this->order($cashierId)->with('table')->first() : null;

        return $order ? $this->present($order) : null;
    }

    public function choose(int $cashierId, ?string $orderType, ?int $tableId): void
    {
        if (! $this->available()) {
            throw new ApiException(403, 'capability_unavailable', 'Tipe pesanan dan meja tidak tersedia untuk profil usaha ini.');
        }

        if ($tableId !== null && $orderType !== self::DINE_IN) {
            throw ValidationException::withMessages(['table_id' => 'Meja hanya untuk pesanan makan di tempat.']);
        }

        if ($orderType === null) {
            $this->order($cashierId)->delete();

            return;
        }

        $outletId = $this->currentOutlet->idOrDefault();

        // Another outlet's table answers the same as a missing one.
        if ($tableId !== null && ! Table::query()->whereKey($tableId)->where('outlet_id', $outletId)->where('status', '!=', Table::STATUS_INACTIVE)->exists()) {
            throw ValidationException::withMessages(['table_id' => 'Meja tidak tersedia di outlet ini.']);
        }

        FnbCartOrder::updateOrCreate(
            ['cashier_id' => $cashierId, 'outlet_id' => $outletId, 'hold_id' => FnbCartOrder::ACTIVE],
            ['order_type' => $orderType, 'table_id' => $tableId]
        );
    }

    public function hold(int $cashierId, string $holdId): void
    {
        $this->order($cashierId)->update(['hold_id' => $holdId]);
    }

    public function resume(int $cashierId, string $holdId): void
    {
        $this->order($cashierId)->delete();
        $this->order($cashierId, $holdId)->update(['hold_id' => FnbCartOrder::ACTIVE]);
    }

    public function forget(int $cashierId, string $holdId): void
    {
        $this->order($cashierId, $holdId)->delete();
    }

    public function held(int $cashierId): array
    {
        if (! $this->available()) {
            return [];
        }

        return FnbCartOrder::query()
            ->with('table')
            ->where('cashier_id', $cashierId)
            ->where('hold_id', '!=', FnbCartOrder::ACTIVE)
            ->get()
            ->mapWithKeys(fn (FnbCartOrder $order) => [$order->hold_id => $this->present($order)])
            ->all();
    }

    public function record(int $cashierId, int $transactionId, ?int $outletId): void
    {
        $order = $this->available() ? $this->order($cashierId)->with('table')->first() : null;

        if (! $order) {
            return;
        }

        // The table can be deactivated while the order is on hold.
        if ($order->table && ! $order->table->isActive()) {
            throw ValidationException::withMessages(['table_id' => "Meja {$order->table->name} sudah tidak aktif. Pilih meja lain."]);
        }

        FnbTransactionSnapshot::create([
            'transaction_id' => $transactionId,
            'outlet_id' => $outletId,
            'order_type' => $order->order_type,
            'table_id' => $order->table?->id,
            'table_name' => $order->table?->name,
            'display' => ['table_location' => $order->table?->location],
        ]);

        $order->delete();
    }

    public function forSales(array $transactionIds): array
    {
        return FnbTransactionSnapshot::query()
            ->whereIn('transaction_id', $transactionIds)
            ->whereNotNull('order_type')
            ->get()
            ->mapWithKeys(fn (FnbTransactionSnapshot $snapshot) => [$snapshot->transaction_id => [
                'order_type' => $snapshot->order_type,
                'table' => $snapshot->table_name !== null ? ['id' => $snapshot->table_id, 'name' => $snapshot->table_name] : null,
            ]])
            ->all();
    }

    public function queueNumbers(array $transactionIds): array
    {
        return $this->orderQueue->numbersFor($transactionIds);
    }

    private function available(): bool
    {
        return $this->capabilities->allows(self::CAPABILITY);
    }

    private function order(int $cashierId, string $holdId = FnbCartOrder::ACTIVE): Builder
    {
        return FnbCartOrder::query()->where('cashier_id', $cashierId)->where('hold_id', $holdId);
    }

    private function present(FnbCartOrder $order): array
    {
        return ['order_type' => $order->order_type, 'table' => $order->table?->only(['id', 'name'])];
    }
}
