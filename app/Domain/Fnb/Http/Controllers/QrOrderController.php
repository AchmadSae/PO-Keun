<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Payment\Models\PaymentSetting;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Fnb\Repositories\TableRepository;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use App\Domain\Fnb\Services\QrMenuService;
use App\Domain\Fnb\Services\QrOrderService;
use App\Domain\Fnb\Services\TableService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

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
     * The public QR menu page shell (no login). The page itself fetches the session
     * and menu through the API below; an unknown or disallowed table answers there.
     */
    public function page(string $qr_uuid)
    {
        return Inertia::render('Fnb/PublicMenu', ['qrUuid' => $qr_uuid]);
    }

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

        return response()->json([
            'success' => true,
            'data' => [
                'table' => $table,
                'session' => $session,
                'menu_url' => route('api.qr.menu', ['session' => $session->session_uuid]),
                'checkout_url' => route('api.qr.checkout', ['session' => $session->session_uuid]),
                // P4-03: the tenant's configured online gateways; cash at the register is a
                // separate, later feature and is not offered here.
                'payment_gateways' => $this->qrPaymentGateways(),
            ],
        ]);
    }

    /**
     * The public menu for a table session (P4-01): products available at the table's
     * outlet, with that outlet's price and stock, grouped by category.
     */
    public function menu(string $session, QrMenuService $qrMenuService)
    {
        $tableSession = $this->sessionRepository->findBySessionUuid($session);

        if (! $tableSession) {
            return response()->json(['success' => false, 'message' => 'Session not found'], 404);
        }

        if ($tableSession->isUnusable()) {
            return response()->json(['success' => false, 'message' => 'Sesi sudah berakhir'], 410);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'table' => ['id' => $tableSession->table->id, 'name' => $tableSession->table->name, 'location' => $tableSession->table->location],
                'session' => ['session_uuid' => $tableSession->session_uuid, 'status' => $tableSession->status, 'expires_at' => $tableSession->expires_at],
                'categories' => $qrMenuService->forSession($tableSession),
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

        if ($tableSession->isUnusable()) {
            return response()->json(['success' => false, 'message' => 'Sesi sudah berakhir'], 410);
        }

        if (! in_array($tableSession->status, self::CHECKOUT_STATUSES, true)) {
            return response()->json(['success' => false, 'message' => 'Sesi tidak menerima pesanan baru'], 422);
        }

        $payload = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.qty' => 'required|integer|min:1|max:999',
            // P4-02: only the ids are trusted; any price the client sends for a modifier is ignored.
            'items.*.modifier_ids' => 'nullable|array',
            'items.*.modifier_ids.*' => 'integer|exists:modifiers,id',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'payment_method' => 'required|string|max:50',
            // P4-06: pre-order, a pickup time in the future; the order still queues now,
            // it only stays off the kitchen/queue screens until that time (QrOrderService).
            'pickup_at' => 'nullable|date|after:now',
        ]);

        // create draft transaction and return payment URL via existing PaymentGatewayManager flow
        // ADR-0004/0005: the order belongs to the outlet of the table and records its table and session.
        try {
            $transaction = $this->qrOrderService->createDraftTransactionFromCart($payload, $paymentGatewayManager, $tableSession);
        } catch (PaymentGatewayException $e) {
            // P4-03: the order is never left pending with no way to pay; the whole checkout
            // fails and the customer can retry instead of being stuck with a dead order.
            return response()->json(['success' => false, 'message' => 'Gagal membuat tautan pembayaran. Silakan coba lagi.'], 502);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'invoice' => $transaction->invoice,
                'grand_total' => (int) $transaction->grand_total,
                'payment_url' => $transaction->payment_url ?? null,
                // P4-03: the public order-status/receipt page, keyed by an opaque token.
                'status_url' => route('fnb.order.status', $transaction->public_receipt_token),
            ],
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    private function qrPaymentGateways(): array
    {
        $setting = PaymentSetting::first();

        if (! $setting) {
            return [];
        }

        return collect($setting->enabledGateways())
            ->whereIn('value', [PaymentSetting::GATEWAY_MIDTRANS, PaymentSetting::GATEWAY_XENDIT])
            ->map(fn (array $gateway) => ['value' => $gateway['value'], 'label' => $gateway['label']])
            ->values()
            ->all();
    }
}
