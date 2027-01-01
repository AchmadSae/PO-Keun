<?php

namespace App\Domain\Core\Cashier\Http\Controllers;

use App\Domain\Core\Cashier\Http\Requests\CloseCashierShiftRequest;
use App\Domain\Core\Cashier\Http\Requests\ConfirmPasswordForForceCloseRequest;
use App\Domain\Core\Cashier\Http\Requests\StoreCashierShiftRequest;
use App\Domain\Core\Cashier\Models\CashierShift;
use App\Domain\Core\Cashier\Services\CashierShiftDesk;
use App\Domain\Core\Cashier\Services\CashierShiftService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierShiftController extends Controller
{
    public function __construct(
        private readonly CashierShiftService $cashierShiftService,
        private readonly CashierShiftDesk $shifts
    ) {}

    public function index(Request $request): Response
    {
        $filters = [
            'cashier_id' => $request->input('cashier_id'),
            'status' => $request->input('status'),
            'opened_from' => $request->input('opened_from'),
            'opened_to' => $request->input('opened_to'),
        ];

        $query = $this->shifts->query($request->user(), $filters);
        $shifts = $query->paginate(10)->withQueryString();
        $shifts->through(fn (CashierShift $shift) => $this->shifts->present($shift));

        $activeShift = $this->cashierShiftService->getActiveShiftForUser($request->user()->id);
        $cashiers = $this->shifts->canForceClose($request->user())
            ? User::query()->orderBy('name')->get(['id', 'name'])
            : collect([$request->user()->only(['id', 'name'])]);

        return Inertia::render('Dashboard/CashierShifts/Index', [
            'shifts' => $shifts,
            'filters' => $filters,
            'cashiers' => $cashiers,
            'activeShift' => $activeShift ? $this->shifts->present($activeShift) : null,
            'canForceClose' => $this->shifts->canForceClose($request->user()),
        ]);
    }

    public function show(Request $request, CashierShift $cashierShift): Response
    {
        $cashierShift = $this->shifts->find($request->user(), $cashierShift);

        return Inertia::render('Dashboard/CashierShifts/Show', [
            'cashierShift' => $this->shifts->present($cashierShift),
            'canForceClose' => $this->shifts->canForceClose($request->user()),
        ]);
    }

    public function store(StoreCashierShiftRequest $request): RedirectResponse
    {
        $shift = $this->shifts->open($request->user(), (int) $request->validated('opening_cash'), $request->validated('notes'));

        $target = $request->input('redirect_to') === 'transactions'
            ? route('transactions.index')
            : route('cashier-shifts.show', $shift);

        return redirect($target)->with('success', 'Shift kasir berhasil dibuka.');
    }

    public function close(CloseCashierShiftRequest $request, CashierShift $cashierShift, ConfirmPasswordForForceCloseRequest $confirmPasswordRequest): RedirectResponse
    {
        try {
            $closedShift = $this->shifts->close(
                $request->user(),
                $cashierShift,
                (int) $request->validated('actual_cash'),
                $request->validated('close_notes'),
                $confirmPasswordRequest->recentlyConfirmed(),
                $request->route()?->getName(),
            );
        } catch (ApiException) {
            // Force close without a recent password confirmation: confirm, then come back here.
            $intended = $request->headers->get('referer') ?: route('cashier-shifts.show', $cashierShift);
            $request->session()->put('url.intended', $intended);
            $request->session()->put('security.step_up_context', [
                'route' => $request->route()?->getName(),
                'method' => $request->method(),
                'intended' => $intended,
                'target' => $cashierShift->id,
            ]);

            return redirect()->route('password.confirm');
        }

        return to_route('cashier-shifts.show', $closedShift)->with('success', 'Shift kasir berhasil ditutup.');
    }
}
