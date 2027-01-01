<?php

namespace App\Domain\Core\Customer\Services;

use App\Domain\Core\Customer\Models\Customer;
use App\Domain\Core\Sales\Models\Transaction;
use Illuminate\Support\Collection;

/** What a customer bought at the current outlet, and what the members bring in. */
class CustomerHistoryService
{
    /** @return Transaction with total_transactions, total_spent and last_visit */
    public function stats(Customer $customer): Transaction
    {
        return Transaction::where('customer_id', $customer->id)
            ->selectRaw('
                COUNT(*) as total_transactions,
                SUM(grand_total) as total_spent,
                MAX(created_at) as last_visit
            ')
            ->first();
    }

    public function recentTransactions(Customer $customer): Collection
    {
        return Transaction::where('customer_id', $customer->id)
            ->select('id', 'invoice', 'grand_total', 'payment_method', 'payment_status', 'created_at')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();
    }

    public function frequentProducts(Customer $customer): Collection
    {
        return Transaction::where('customer_id', $customer->id)
            ->join('transaction_details', 'transactions.id', '=', 'transaction_details.transaction_id')
            ->join('products', 'transaction_details.product_id', '=', 'products.id')
            ->selectRaw('products.id, products.title, SUM(transaction_details.qty) as total_qty')
            ->groupBy('products.id', 'products.title')
            ->orderByDesc('total_qty')
            ->limit(3)
            ->get();
    }

    public function memberSummary(): array
    {
        $members = Customer::query()->members();
        $total = (clone $members)->count();
        $repeat = (clone $members)->where('loyalty_transaction_count', '>', 1)->count();
        $top = (clone $members)->orderByDesc('loyalty_total_spent')->first(['id', 'name', 'loyalty_total_spent']);

        return [
            'total_members' => $total,
            'active_members' => (clone $members)->where('is_loyalty_member', true)->count(),
            'member_revenue' => (int) Transaction::query()->whereIn('customer_id', (clone $members)->select('id'))->sum('grand_total'),
            'repeat_members' => $repeat,
            'repeat_rate' => $total > 0 ? round(($repeat / $total) * 100, 1) : 0,
            'top_member' => $top ? ['id' => $top->id, 'name' => $top->name, 'total_spent' => (int) $top->loyalty_total_spent] : null,
        ];
    }
}
