<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Fnb\Repositories\TableRepository;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use App\Domain\Fnb\Services\QrOrderService;
use App\Domain\Fnb\Services\TableService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class QrOrderController extends Controller
{
    /** Session states in which a checkout may still be placed. */
    private const CHECKOUT_STATUSES = ['ordering', 'waiting_payment'];

    public function __construct(
        private readonly TableRepository $tableRepository,
        private readonly TableService $tableService,
        private readonly QrOrderService $qrOrderService,
        private readonly TableSessionRepository $sessionRepository
    ) {}

    /**
     * Open or create a session by QR UUID and return initial menu data
     */
    public function open(Request $request, $qr_uuid)
    {
        $table = $this->tableRepository->findByQrUuid($qr_uuid);

        if (! $table) {
            return response()->json(['success' => false, 'message' => 'Table not found'], 404);
        }

        $session = $this->tableService->openOrCreateSessionByQr($qr_uuid);

        // Minimal data: table and session UUID; frontend will fetch menu via existing APIs
        return response()->json([
            'success' => true,
            'data' => [
                'table' => $table,
                'session' => $session,
                'menu_url' => route('products.index'),
                'checkout_url' => route('api.qr.checkout', ['session' => $session->session_uuid]),
            ],
        ]);
    }

    /**
     * Checkout a QR order. The total is computed on the server from the ordered items (P3-04);
     * a client-supplied `grand_total` is not part of the contract and is ignored.
     */
    public function checkout(Request $request, string $session, PaymentGatewayManager $paymentGatewayManager)
    {
        $tableSession = $this->sessionRepository->findBySessionUuid($session);

        if (! $tableSession) {
            return response()->json(['success' => false, 'message' => 'Session not found'], 404);
        }

        if (! in_array($tableSession->status, self::CHECKOUT_STATUSES, true)) {
            return response()->json(['success' => false, 'message' => 'Session is closed'], 422);
        }

        $payload = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|integer|distinct|exists:products,id',
            'items.*.qty' => 'required|integer|min:1|max:999',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'payment_method' => 'required|string|max:50',
        ]);

        // create draft transaction and return payment URL via existing PaymentGatewayManager flow
        // ADR-0004/0005: the order belongs to the outlet of the table and records its table and session.
        $transaction = $this->qrOrderService->createDraftTransactionFromCart($payload, $paymentGatewayManager, $tableSession);

        return response()->json([
            'success' => true,
            'data' => [
                'invoice' => $transaction->invoice,
                'grand_total' => (int) $transaction->grand_total,
                'payment_url' => $transaction->payment_url ?? null,
            ],
        ]);
    }
}
