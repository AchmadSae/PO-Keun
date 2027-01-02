<?php

namespace App\Domain\Core\Sales\Http\Controllers\Api\V1;

use App\Domain\Core\Sales\Http\Requests\ApiCheckoutRequest;
use App\Domain\Core\Sales\Http\Resources\TransactionResource;
use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Core\Sales\Services\CheckoutService;
use App\Domain\Core\Sales\Services\SoldExtras;
use App\Domain\Core\Sales\Services\TransactionPaymentService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Api\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TransactionController extends Controller
{
    public function __construct(private readonly SoldExtras $soldExtras) {}

    /** Riwayat transaksi kasir ini (super-admin: semua kasir) */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'invoice' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $query = $this->visibleTo($request->user())
            ->when($filters['invoice'] ?? null, fn (Builder $query, $invoice) => $query->whereLike('invoice', '%'.$invoice.'%'))
            ->when($filters['start_date'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['end_date'] ?? null, fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return Pagination::collection($query, $request, TransactionResource::class, $this->soldExtras->load(...));
    }

    /** Detail transaksi */
    public function show(Request $request, int $transaction): JsonResponse
    {
        return $this->respond($this->visibleTo($request->user())->findOrFail($transaction));
    }

    /** Checkout keranjang aktif */
    public function store(ApiCheckoutRequest $request, CheckoutService $checkout): JsonResponse
    {
        $result = $checkout->checkout($request->toInput(requireStock: true, requireModifiers: true));

        if (! $result->transaction) {
            throw new ApiException(422, 'payment_gateway_unavailable', (string) $result->error);
        }

        // The sale is saved even when the gateway gave no payment link; payment_error says why.
        return $this->respond($result->transaction, 201, ['payment_error' => $result->error]);
    }

    /** Konfirmasi pembayaran transfer bank atau QR tunai */
    public function confirmPayment(Transaction $transaction, TransactionPaymentService $payments): JsonResponse
    {
        if (! $payments->confirm($transaction)) {
            throw new ApiException(422, 'already_paid', 'Transaksi sudah dibayar.');
        }

        return $this->respond($transaction->refresh());
    }

    private function visibleTo(User $user): Builder
    {
        return Transaction::query()
            ->with(TransactionResource::RELATIONS)
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('cashier_id', $user->id));
    }

    private function respond(Transaction $transaction, int $status = 200, array $extra = []): JsonResponse
    {
        $this->soldExtras->load(collect([$transaction->load(TransactionResource::RELATIONS)]));
        $resource = new TransactionResource($transaction);

        return response()->json(['data' => [...$resource->resolve(), ...$extra]], $status);
    }
}
