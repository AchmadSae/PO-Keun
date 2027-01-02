<?php

namespace App\Domain\Core\Sales\Http\Resources;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Models\TransactionDetail;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * A sale for the cashier: no cost or profit. Needs the relations in RELATIONS and SoldExtras::load().
 *
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    public const RELATIONS = [
        'outlet:id,name',
        'cashier:id,name',
        'customer:id,name',
        'bankAccount:id,bank_name,account_number,account_name',
        'receivable',
        'details.salesReturnItems.salesReturn:id,status',
    ];

    public function toArray(Request $request): array
    {
        $items = $this->details->map(fn (TransactionDetail $detail) => $this->item($detail));
        $document = fn (string $name, array $extra = []) => route('api.v1.documents.transactions.'.$name, ['invoice' => $this->invoice, ...$extra], false);

        return [
            'id' => $this->id,
            'invoice' => $this->invoice,
            'created_at' => Carbon::parse($this->getRawOriginal('created_at'))->toIso8601String(),
            'outlet' => $this->outlet?->only(['id', 'name']),
            'cashier' => $this->cashier?->only(['id', 'name']),
            'cashier_shift_id' => $this->cashier_shift_id,
            'customer' => $this->customer?->only(['id', 'name']),
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'payment_reference' => $this->payment_reference,
            'payment_url' => $this->payment_url,
            'bank_account' => $this->bankAccount?->only(['id', 'bank_name', 'account_number', 'account_name']),
            'discount' => (int) $this->discount,
            'loyalty_points_earned' => (int) $this->loyalty_points_earned,
            'loyalty_points_redeemed' => (int) $this->loyalty_points_redeemed,
            'loyalty_discount_total' => (int) $this->loyalty_discount_total,
            'voucher_code' => $this->customer_voucher_code,
            'voucher_discount_total' => (int) $this->customer_voucher_discount,
            'shipping_cost' => (int) $this->shipping_cost,
            'grand_total' => (int) $this->grand_total,
            'cash' => (int) $this->cash,
            'change' => (int) $this->change,
            'receivable' => $this->receivable ? [
                'id' => $this->receivable->id,
                'total' => (int) $this->receivable->total,
                'paid' => (int) $this->receivable->paid,
                'due_date' => $this->receivable->due_date ? Carbon::parse($this->receivable->due_date)->toDateString() : null,
                'status' => $this->receivable->status,
            ] : null,
            /** @var array{order_type: 'dine_in'|'takeaway', table: array{id: int|null, name: string}|null}|null */
            'order' => $this->resource->getAttribute('order'),
            /** @var string|null */
            'queue_number' => $this->resource->getAttribute('queue_number'),
            'total_items' => (int) $items->sum('qty'),
            'can_return' => $items->contains(fn (array $item) => $item['returnable_qty'] > 0),
            'items' => $items,
            'documents' => [
                'invoice' => $document('invoice'),
                'receipt_58' => $document('receipt', ['size' => '58']),
                'receipt_80' => $document('receipt', ['size' => '80']),
                'shipping' => $document('shipping'),
                // Public link for the customer.
                'share' => route('transactions.public', $this->invoice),
            ],
        ];
    }

    private function item(TransactionDetail $detail): array
    {
        $returned = (int) $detail->salesReturnItems
            ->filter(fn ($item) => $item->salesReturn?->status === 'completed')
            ->sum('qty_return');

        return [
            'id' => $detail->id,
            'product_id' => $detail->product_id,
            'product_variant_id' => $detail->product_variant_id,
            'product_unit_id' => $detail->product_unit_id,
            'title' => $detail->product_title,
            'sku' => $detail->product_sku,
            'barcode' => $detail->product_barcode,
            'variant_label' => $detail->variant_label,
            'unit_label' => $detail->unit_label,
            'qty' => (int) $detail->qty,
            'base_unit_price' => (int) $detail->base_unit_price,
            'unit_price' => (int) $detail->unit_price,
            'discount_total' => (int) $detail->discount_total,
            // Without modifiers, which are in modifier_total.
            'line_total' => (int) $detail->price,
            /** @var list<array{group_name: string, name: string, price_delta: int}> */
            'modifiers' => array_map(fn (array $modifier) => Arr::only($modifier, ['group_name', 'name', 'price_delta']), $detail->extras['modifiers']),
            /** @var int */
            'modifier_total' => $detail->extras['modifier_total'],
            /** @var string|null */
            'note' => $detail->extras['note'],
            'pricing_rule_name' => $detail->pricing_rule_name,
            'returned_qty' => $returned,
            /** @var int */
            'returnable_qty' => max(0, (int) $detail->qty - $returned),
        ];
    }
}
