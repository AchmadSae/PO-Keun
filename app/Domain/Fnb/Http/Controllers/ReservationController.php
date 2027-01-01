<?php

namespace App\Domain\Fnb\Http\Controllers;

use App\Domain\Fnb\Http\Requests\ReservationRequest;
use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Services\ReservationService;
use App\Domain\Shared\Outlet\CurrentOutlet;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ReservationController extends Controller
{
    public function __construct(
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

    public function store(ReservationRequest $request)
    {
        $this->reservationService->create($this->currentOutlet->idOrDefault(), $request->validated());

        return redirect()->route('reservations.index')->with('success', 'Reservasi berhasil dibuat.');
    }

    public function updateStatus(Request $request, FnbReservation $fnbReservation)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(FnbReservation::STATUSES)],
        ]);

        $this->reservationService->transition($fnbReservation, $validated['status']);

        return back()->with('success', 'Status reservasi diperbarui.');
    }
}
