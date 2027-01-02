<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Core\Outlet\Models\Outlet;
use App\Domain\Core\Payment\Exceptions\PaymentGatewayException;
use App\Domain\Core\Payment\Services\PaymentGatewayManager;
use App\Domain\Fnb\Http\Requests\PublicCheckoutRequest;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Fnb\Repositories\TableSessionRepository;
use App\Domain\Fnb\Services\OrderQueueService;
use App\Domain\Fnb\Services\PublicOrderService;
use App\Domain\Fnb\Services\QrMenuService;
use App\Domain\Fnb\Services\QrOrderService;
use App\Domain\Fnb\Services\QueueDisplayService;
use App\Domain\Fnb\Services\TableService;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;

/**
 * What a customer or a screen opens without logging in: the unguessable QR, session, order or
 * display token in the path is the access. The same flow as /api/qr/*, in the format of ADR-0008.
 */
class PublicController extends Controller
{
    public function __construct(private readonly TableSessionRepository $sessions) {}

    /** Buka sesi meja dari QR */
    public function open(string $qr_uuid, TableService $tables, QrOrderService $orders): JsonResponse
    {
        $session = $tables->openOrCreateSessionByQr($qr_uuid) ?? abort(404);

        return response()->json(['data' => [...$this->table($session), 'payment_gateways' => $orders->onlineGateways()]]);
    }

    /** Menu untuk sesi meja */
    public function menu(string $session, QrMenuService $menu): JsonResponse
    {
        $tableSession = $this->session($session);

        return response()->json(['data' => [...$this->table($tableSession), 'categories' => $menu->forSession($tableSession)]]);
    }

    /** Kirim pesanan dari sesi meja */
    public function checkout(PublicCheckoutRequest $request, string $session, QrOrderService $orders, OrderQueueService $queue, PaymentGatewayManager $gateways): JsonResponse
    {
        $tableSession = $this->session($session);

        if (! $tableSession->acceptsOrders()) {
            throw new ApiException(422, 'table_session_closed', 'Sesi tidak menerima pesanan baru.');
        }

        try {
            $transaction = $orders->createDraftTransactionFromCart($request->validated(), $gateways, $tableSession);
        } catch (PaymentGatewayException) {
            throw new ApiException(422, 'payment_gateway_unavailable', 'Gagal membuat tautan pembayaran. Silakan coba lagi.');
        }

        return response()->json(['data' => [
            'invoice' => $transaction->invoice,
            'grand_total' => (int) $transaction->grand_total,
            /** @var string */
            'queue_number' => $queue->numbersFor([$transaction->id])[$transaction->id],
            'payment_url' => $transaction->payment_url,
            'order_token' => $transaction->public_receipt_token,
        ]], 201);
    }

    /** Status pesanan dan struk */
    public function order(string $token, PublicOrderService $orders): JsonResponse
    {
        return response()->json(['data' => $orders->present($orders->findByToken($token) ?? abort(404))]);
    }

    /** Isi layar antrean */
    public function queueDisplay(string $display_token, QueueDisplayService $displays): JsonResponse
    {
        $display = FnbQueueDisplay::query()->where('token', $display_token)->firstOrFail();

        return response()->json(['data' => [
            'outlet_name' => Outlet::find($display->outlet_id)?->name,
            ...$displays->present($display->outlet_id),
        ]]);
    }

    private function session(string $uuid): TableSession
    {
        $session = $this->sessions->findBySessionUuid($uuid) ?? abort(404);

        if ($session->isUnusable()) {
            throw new ApiException(410, 'table_session_expired', 'Sesi sudah berakhir. Pindai ulang QR di meja.');
        }

        return $session;
    }

    private function table(TableSession $session): array
    {
        return [
            'table' => $session->table->only(['id', 'name', 'location']),
            'session' => $session->only(['session_uuid', 'status', 'expires_at']),
        ];
    }
}
