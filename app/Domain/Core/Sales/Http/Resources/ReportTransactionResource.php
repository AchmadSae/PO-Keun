<?php

namespace App\Domain\Core\Sales\Http\Resources;

use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A sale as a row of the sales and profit reports (SalesReportService::transactions()).
 *
 * @mixin Transaction
 */
class ReportTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice' => $this->invoice,
            'created_at' => Carbon::parse($this->getRawOriginal('created_at'))->toIso8601String(),
            'outlet' => $this->outlet?->only(['id', 'name']),
            'cashier' => $this->cashier?->only(['id', 'name']),
            'customer' => $this->customer?->only(['id', 'name']),
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'discount' => (int) $this->discount,
            'grand_total' => (int) $this->grand_total,
            'total_items' => (int) $this->total_items,
            'total_profit' => (int) $this->total_profit,
        ];
    }
}
