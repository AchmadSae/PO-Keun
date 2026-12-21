<?php

namespace App\Domain\Fnb\Http\Middleware;

use App\Domain\Core\Sales\Models\Transaction;
use App\Domain\Fnb\Models\FnbQueueDisplay;
use App\Domain\Fnb\Models\Table;
use App\Domain\Fnb\Models\TableSession;
use App\Domain\Shared\Outlet\CurrentOutlet;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public QR requests have no logged-in user, so their outlet is the outlet of the table
 * (ADR-0004). Runs before `capability`, so the check uses that outlet's business profile,
 * and before the controller, so prices, availability and the order use that outlet.
 * An unknown table or session leaves the outlet unset; the controller answers 404.
 */
class ResolveTableOutlet
{
    public function __construct(
        private readonly CurrentOutlet $currentOutlet
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $outletId = match (true) {
            $request->route('qr_uuid') !== null => Table::query()->where('qr_uuid', $request->route('qr_uuid'))->value('outlet_id'),
            $request->route('session') !== null => TableSession::query()
                ->join('tables', 'tables.id', '=', 'table_sessions.table_id')
                ->where('table_sessions.session_uuid', $request->route('session'))
                ->value('tables.outlet_id'),
            // P4-03: the public order-status/receipt endpoints identify the transaction by its
            // opaque token; the outlet is the one the order was placed at.
            $request->route('token') !== null => Transaction::query()
                ->where('public_receipt_token', $request->route('token'))
                ->value('outlet_id'),
            // P4-04: the queue display screen identifies its outlet by its own opaque token.
            $request->route('display_token') !== null => FnbQueueDisplay::query()
                ->where('token', $request->route('display_token'))
                ->value('outlet_id'),
            default => null,
        };

        if ($outletId !== null) {
            $this->currentOutlet->set((int) $outletId);
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $this->currentOutlet->forget();
    }
}
