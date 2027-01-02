<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbOrderQueue;
use App\Domain\Fnb\Models\FnbTransactionDetailNote;
use App\Domain\Fnb\Models\TransactionDetailModifier;

/**
 * Public order-status/receipt data for a QR order (P4-03), looked up only by its opaque
 * `public_receipt_token` — never the database id or the sequential invoice. The same payload
 * serves both the "waiting for payment" status view and, once paid, the receipt.
 */
class PublicOrderService
{
    public function __construct(private readonly QueueNumberFormatter $queueNumberFormatter) {}

    public function findByToken(string $token): ?Transaction
    {
        return Transaction::query()
            ->where('origin', 'qr')
            ->where('public_receipt_token', $token)
            ->with(['details.product:id,title', 'outlet:id,name,address,phone'])
            ->first();
    }

    public function present(Transaction $transaction): array
    {
        $detailIds = $transaction->details->pluck('id');
        $modifiersByDetail = TransactionDetailModifier::query()
            ->whereIn('transaction_detail_id', $detailIds)
            ->get()
            ->groupBy('transaction_detail_id');

        $notes = FnbTransactionDetailNote::query()->whereIn('transaction_detail_id', $detailIds)->pluck('note', 'transaction_detail_id');

        $queue = FnbOrderQueue::query()->where('transaction_id', $transaction->id)->first();

        return [
            'invoice' => $transaction->invoice,
            'payment_status' => $transaction->payment_status,
            'payment_method' => $transaction->payment_method,
            // The payment link is only useful while the order is still waiting to be paid.
            'payment_url' => $transaction->payment_status === 'pending' ? $transaction->payment_url : null,
            'grand_total' => (int) $transaction->grand_total,
            // P4-04: the customer-facing number ("INV-001"), not the raw integer.
            'queue_number' => $queue ? $this->queueNumberFormatter->format($queue->queue_number) : null,
            'queue_status' => $queue?->status,
            'outlet' => $transaction->outlet ? [
                'name' => $transaction->outlet->name,
                'address' => $transaction->outlet->address,
                'phone' => $transaction->outlet->phone,
            ] : null,
            /** @var list<array{product_title: string|null, qty: int, unit_price: int, price: int, note: string|null, modifiers: list<array{group_name: string, modifier_name: string, price_delta: int, qty: int}>}> */
            'items' => $transaction->details->map(fn ($detail) => [
                'product_title' => $detail->product_title ?? $detail->product?->title,
                'qty' => (int) $detail->qty,
                'unit_price' => (int) $detail->unit_price,
                'price' => (int) $detail->price,
                'note' => $notes->get($detail->id),
                'modifiers' => ($modifiersByDetail->get($detail->id) ?? collect())->map(fn ($modifier) => [
                    'group_name' => $modifier->group_name,
                    'modifier_name' => $modifier->modifier_name,
                    'price_delta' => (int) $modifier->price_delta,
                    'qty' => (int) $modifier->qty,
                ])->values(),
            ])->values(),
            'created_at' => $transaction->created_at,
        ];
    }
}
