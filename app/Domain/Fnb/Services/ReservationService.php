<?php

namespace App\Domain\Fnb\Services;

use App\Domain\Fnb\Models\FnbReservation;
use App\Domain\Shared\Capabilities\CapabilityChecker;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Table reservations (P4-06): a booking for a time window, one table at a time. Two active
 * (booked|seated) reservations on the same table must not overlap in time.
 */
class ReservationService
{
    private const DEFAULT_DURATION_MINUTES = 90;

    private const TRANSITIONS = [
        'booked' => ['seated', 'cancelled', 'no_show'],
        'seated' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    public function __construct(private readonly CapabilityChecker $capabilities) {}

    /** @return Collection<int, FnbReservation> every reservation of the outlet, soonest first */
    public function forOutlet(int $outletId): Collection
    {
        return FnbReservation::query()
            ->where('outlet_id', $outletId)
            ->with('table:id,name')
            ->orderBy('reserved_at')
            ->get();
    }

    /** @param  array{table_id: int, customer_name: string, phone: string, party_size: int, reserved_at: string}  $data */
    public function create(int $outletId, array $data): FnbReservation
    {
        $duration = (int) $this->capabilities->config('fnb.reservation_duration_minutes', self::DEFAULT_DURATION_MINUTES);
        // A timezone-naive reserved_at means the tenant's own wall-clock time. Converted to
        // the app's own timezone right away: Eloquent's datetime cast formats a Carbon
        // instance for storage in whatever timezone it already carries without converting it
        // first, so leaving it in the tenant's timezone here would silently store the wrong
        // instant (off by the tenant's UTC offset) once it round-trips through the DB.
        $start = Carbon::parse($data['reserved_at'], tenant('timezone') ?: config('app.timezone'))
            ->setTimezone(config('app.timezone'));
        $end = $start->clone()->addMinutes($duration);

        return DB::transaction(function () use ($outletId, $data, $duration, $start, $end) {
            // Lock the table row first, before reading its reservations, so two concurrent
            // bookings of the same table are serialized instead of both passing the overlap
            // check against a row the other has not committed yet (the lesson from P4-04).
            DB::table('tables')->where('id', $data['table_id'])->lockForUpdate()->first();

            $overlaps = FnbReservation::withoutOutletScope()
                ->where('outlet_id', $outletId)
                ->where('table_id', $data['table_id'])
                ->whereIn('status', FnbReservation::ACTIVE_STATUSES)
                ->get()
                ->contains(fn (FnbReservation $existing) => $start->lt($existing->endsAt()) && $end->gt($existing->reserved_at));

            if ($overlaps) {
                throw ValidationException::withMessages([
                    'reserved_at' => 'Meja ini sudah dipesan pada rentang waktu tersebut.',
                ]);
            }

            return FnbReservation::create([
                'outlet_id' => $outletId,
                'table_id' => $data['table_id'],
                'customer_name' => $data['customer_name'],
                'phone' => $data['phone'],
                'party_size' => $data['party_size'],
                'reserved_at' => $start,
                'duration_minutes' => $duration,
                'status' => 'booked',
            ]);
        });
    }

    public function transition(FnbReservation $reservation, string $status): FnbReservation
    {
        $allowed = self::TRANSITIONS[$reservation->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Status tidak bisa diubah dari \"{$reservation->status}\" ke \"{$status}\".",
            ]);
        }

        $reservation->update(['status' => $status]);

        return $reservation;
    }
}
