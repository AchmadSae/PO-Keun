<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Fnb\Repositories\TableRepository;
use App\Domain\Fnb\Services\QrOrderService;
use App\Domain\Fnb\Services\TableService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class QrOrderController extends Controller
{
    public function __construct(
        private readonly TableRepository $tableRepository,
        private readonly TableService $tableService,
        private readonly QrOrderService $qrOrderService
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

    public function checkout(Request $request, $session, PaymentGatewayManager $paymentGatewayManager)
    {
        $payload = $request->validate([
            'customer_id' => 'nullable|integer|exists:customers,id',
            'grand_total' => 'required|integer|min:0',
            'payment_method' => 'required|string',
        ]);

        // create draft transaction and return payment URL via existing PaymentGatewayManager flow
        $transaction = $this->qrOrderService->createDraftTransactionFromCart($payload, $paymentGatewayManager);

        return response()->json([
            'success' => true,
            'data' => [
                'invoice' => $transaction->invoice,
                'payment_url' => $transaction->payment_url ?? null,
            ],
        ]);
    }
}
