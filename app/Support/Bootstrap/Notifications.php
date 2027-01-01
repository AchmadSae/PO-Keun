<?php

namespace App\Support\Bootstrap;

use App\Domain\Core\Catalog\Models\Product;
use App\Domain\Core\Catalog\Models\ProductNotificationRead;
use App\Domain\Core\Customer\Models\Receivable;
use App\Domain\Core\Purchasing\Models\Payable;
use Illuminate\Database\Eloquent\Collection;

/**
 * The header notifications, shared by the Inertia shared props and /api/v1/notifications.
 * Returns models; each client formats them. $outletId null means no outlet filter.
 */
class Notifications
{
    /** Out-of-stock products the user has not marked as read. */
    public function lowStock(int $userId, ?int $outletId): Collection
    {
        return Product::query()
            ->whereStockAt($outletId, '<=', 0)
            ->withOutletFigures($outletId)
            ->whereNotExists(function ($query) use ($userId) {
                $query->selectRaw('1')
                    ->from('product_notification_reads as pr')
                    ->whereColumn('pr.product_id', 'products.id')
                    ->where('pr.user_id', $userId)
                    ->whereColumn('pr.updated_at', '>=', 'products.updated_at');
            })
            ->orderByDesc('products.updated_at')
            ->limit(10)
            ->get();
    }

    /** Unpaid receivables that are due within three days or overdue. */
    public function dueReceivables(): Collection
    {
        return Receivable::whereNot('status', 'paid')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(3))
            ->orderBy('due_date')
            ->limit(5)
            ->get(['id', 'invoice', 'customer_id', 'due_date', 'total', 'paid', 'status']);
    }

    /** Unpaid payables that are due within three days or overdue. */
    public function duePayables(): Collection
    {
        return Payable::whereNot('status', 'paid')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays(3))
            ->orderBy('due_date')
            ->limit(5)
            ->get(['id', 'document_number', 'due_date', 'total', 'paid', 'status']);
    }

    public function markLowStockRead(int $userId, int $productId): void
    {
        ProductNotificationRead::updateOrCreate(['user_id' => $userId, 'product_id' => $productId], []);
    }

    public function markAllLowStockRead(int $userId, ?int $outletId): void
    {
        $payload = Product::query()
            ->whereStockAt($outletId, '<=', 0)
            ->pluck('id')
            ->map(fn ($productId) => [
                'user_id' => $userId,
                'product_id' => $productId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        if ($payload->isNotEmpty()) {
            ProductNotificationRead::upsert($payload->all(), ['user_id', 'product_id'], ['updated_at']);
        }
    }
}
