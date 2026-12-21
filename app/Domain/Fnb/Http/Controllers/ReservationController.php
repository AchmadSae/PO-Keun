<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\ReservationService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ReservationController extends Controller
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly ReservationService $reservationService,
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function index()
    {
        return Inertia::render('Dashboard/Reservations/Index', [
            'reservations' => $this->reservationService->forOutlet($this->currentOutlet->idOrDefault()),
            'tables' => Table::query()->orderBy('name')->get(['id', 'name', 'capacity']),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'table_id' => ['required', 'integer'],
            'customer_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'party_size' => ['required', 'integer', 'min:1'],
            'reserved_at' => ['required', 'date', 'after:now'],
        ]);

        // table_id is checked through the (outlet-scoped) Eloquent model, not Rule::exists,
        // which would query the table unscoped and let another outlet's table be booked here.
        if (! Table::query()->whereKey($validated['table_id'])->exists()) {
            throw ValidationException::withMessages(['table_id' => 'Meja tidak ditemukan.']);
        }

        $reservation = $this->reservationService->create($this->currentOutlet->idOrDefault(), $validated);

        $this->auditLogService->log(
            event: 'fnb_reservation.created',
            module: 'reservations',
            auditable: $reservation,
            description: "Reservasi dibuat untuk {$reservation->customer_name}.",
            after: $this->auditPayload($reservation)
        );

        return redirect()->route('reservations.index')->with('success', 'Reservasi berhasil dibuat.');
    }

    public function updateStatus(Request $request, FnbReservation $fnbReservation)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(FnbReservation::STATUSES)],
        ]);

        $before = $fnbReservation->status;

        $this->reservationService->transition($fnbReservation, $validated['status']);

        $this->auditLogService->log(
            event: 'fnb_reservation.status_changed',
            module: 'reservations',
            auditable: $fnbReservation,
            description: "Status reservasi diubah dari \"{$before}\" ke \"{$validated['status']}\".",
            before: ['status' => $before],
            after: ['status' => $validated['status']]
        );

        return back()->with('success', 'Status reservasi diperbarui.');
    }

    private function auditPayload(FnbReservation $reservation): array
    {
        return [
            'table_id' => $reservation->table_id,
            'customer_name' => $reservation->customer_name,
            'phone' => $reservation->phone,
            'party_size' => $reservation->party_size,
            'reserved_at' => (string) $reservation->reserved_at,
            'duration_minutes' => $reservation->duration_minutes,
            'status' => $reservation->status,
        ];
    }
}
