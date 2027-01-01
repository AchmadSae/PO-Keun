<?php

namespace App\Domain\Core\Cashier\Http\Controllers\Api\V1;

use App\Domain\Core\Cashier\Http\Requests\CloseCashierShiftRequest;
use App\Domain\Core\Cashier\Http\Requests\ConfirmPasswordForForceCloseRequest;
use App\Domain\Core\Cashier\Http\Requests\StoreCashierShiftRequest;
use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftDesk;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

class CashierShiftController extends Controller
{
    public function __construct(private readonly CashierShiftDesk $shifts) {}

    /** Daftar shift kasir */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'cashier_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:open,closed,force_closed'],
            'opened_from' => ['nullable', 'date'],
            'opened_to' => ['nullable', 'date'],
        ]);
        $query = $this->shifts->query($request->user(), [
            'cashier_id' => $filters['cashier_id'] ?? null,
            'status' => $filters['status'] ?? null,
            'opened_from' => $filters['opened_from'] ?? null,
            'opened_to' => $filters['opened_to'] ?? null,
        ]);

        return JsonResource::collection(
            Pagination::paginate($query, $request)->through(fn (CashierShift $shift) => $this->shifts->present($shift))
        );
    }

    /** Buka shift kasir */
    public function store(StoreCashierShiftRequest $request): JsonResponse
    {
        $shift = $this->shifts->open($request->user(), (int) $request->validated('opening_cash'), $request->validated('notes'));

        return response()->json(['data' => $this->shifts->present($this->shifts->find($request->user(), $shift))], 201);
    }

    /** Ringkasan satu shift */
    public function show(Request $request, CashierShift $cashierShift): JsonResponse
    {
        return response()->json(['data' => $this->shifts->present($this->shifts->find($request->user(), $cashierShift))]);
    }

    /** Tutup shift sendiri, atau tutup paksa shift kasir lain */
    public function close(CloseCashierShiftRequest $request, CashierShift $cashierShift, ConfirmPasswordForForceCloseRequest $confirmation): JsonResponse
    {
        $closed = $this->shifts->close(
            $request->user(),
            $cashierShift,
            (int) $request->validated('actual_cash'),
            $request->validated('close_notes'),
            $confirmation->recentlyConfirmed(),
            $request->route()?->getName(),
        );

        return response()->json(['data' => $this->shifts->present($closed)]);
    }
}
