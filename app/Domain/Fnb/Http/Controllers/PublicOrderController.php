<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Fnb\Services\PublicOrderService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;

class PublicOrderController extends Controller
{
    public function __construct(
        private readonly PublicOrderService $publicOrderService
    ) {}

    /**
     * The public order-status/receipt page shell (no login). The page itself polls the status
     * API below; an unknown token answers there.
     */
    public function page(string $token)
    {
        return Inertia::render('Fnb/OrderStatus', ['token' => $token]);
    }

    /**
     * Order status and, once paid, receipt data (P4-03): looked up only by the opaque
     * `public_receipt_token`, so a transaction cannot be reached by guessing its id or invoice.
     */
    public function status(string $token)
    {
        $transaction = $this->publicOrderService->findByToken($token);

        if (! $transaction) {
            return response()->json(['success' => false, 'message' => 'Pesanan tidak ditemukan'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->publicOrderService->present($transaction),
        ]);
    }
}
