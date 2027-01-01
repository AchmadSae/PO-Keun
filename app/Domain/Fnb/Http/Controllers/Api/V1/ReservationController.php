<?php

namespace App\Domain\Fnb\Http\Controllers\Api\V1;

use App\Domain\Fnb\Http\Requests\ReservationRequest;
use App\Domain\Fnb\Http\Resources\ReservationResource;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\ReservationService;
use App\Domain\Fnb\Support\TenantTime;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use App\Support\Api\Pagination;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations) {}

    /** Daftar reservasi di outlet aktif */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(FnbReservation::STATUSES)],
            'table_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        // Days are the tenant's; the column is UTC.
        $day = fn (string $date) => Carbon::parse($date, TenantTime::zone());

        return Pagination::collection(
            FnbReservation::query()->with('table:id,name')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['table_id'] ?? null, fn ($query, $table) => $query->where('table_id', $table))
                ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('reserved_at', '>=', $day($from)->startOfDay()->utc()))
                ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('reserved_at', '<=', $day($to)->endOfDay()->utc()))
                ->orderBy('reserved_at')->orderBy('id'),
            $request,
            ReservationResource::class
        );
    }

    /** Pilihan meja untuk reservasi */
    public function tables(Request $request): AnonymousResourceCollection
    {
        return JsonResource::collection(
            Pagination::paginate(Table::query()->where('status', '!=', Table::STATUS_INACTIVE)->orderBy('name')->orderBy('id'), $request)
                ->through(fn (Table $table) => $table->only(['id', 'name', 'capacity', 'location']))
        );
    }

    /** Tambah reservasi */
    public function store(ReservationRequest $request, CurrentOutlet $currentOutlet): JsonResponse
    {
        $reservation = $this->reservations->create($currentOutlet->idOrDefault(), $request->validated());

        return (new ReservationResource($reservation->load('table:id,name')))->response()->setStatusCode(201);
    }

    /** Ubah status reservasi */
    public function updateStatus(Request $request, FnbReservation $fnbReservation): ReservationResource
    {
        $validated = $request->validate(['status' => ['required', Rule::in(FnbReservation::STATUSES)]]);

        return new ReservationResource($this->reservations->transition($fnbReservation, $validated['status'])->load('table:id,name'));
    }
}
