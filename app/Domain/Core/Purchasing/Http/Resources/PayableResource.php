<?php

namespace App\Domain\Core\Purchasing\Http\Resources;

use App\Domain\Core\Purchasing\Models\Payable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A debt to a supplier, of the whole store; `payments` only on its own page.
 *
 * @mixin Payable
 */
class PayableResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_number' => $this->document_number,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier?->only(['id', 'name'])),
            'purchase_order_id' => $this->purchase_order_id,
            'total' => $this->total,
            'paid' => $this->paid,
            'remaining' => $this->remaining,
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->statusNow(),
            'aging_bucket' => $this->aging_bucket,
            'note' => $this->note,
            'created_at' => $this->created_at,
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => $payment->amount,
                'paid_at' => $payment->paid_at?->toDateString(),
                'method' => $payment->method,
                'bank_account' => $payment->bankAccount?->only(['id', 'bank_name', 'account_number', 'account_name']),
                'user' => $payment->user?->only(['id', 'name']),
                'note' => $payment->note,
            ])),
        ];
    }
}
