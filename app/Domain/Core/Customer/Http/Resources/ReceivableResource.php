<?php

namespace App\Domain\Core\Customer\Http\Resources;

use App\Domain\Core\Customer\Models\Receivable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A debt of a customer at the current outlet; `payments` only on its own page.
 *
 * @mixin Receivable
 */
class ReceivableResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice' => $this->invoice,
            'transaction_id' => $this->transaction_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name, 'no_telp' => (string) $this->customer->no_telp] : null),
            'total' => $this->total,
            'paid' => $this->paid,
            'remaining' => $this->remaining,
            'due_date' => $this->due_date?->toDateString(),
            'status' => $this->statusNow(),
            'aging_bucket' => $this->aging_bucket,
            'note' => $this->note,
            'collection_notes' => $this->collection_notes,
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
