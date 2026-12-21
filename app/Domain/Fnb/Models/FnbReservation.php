<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Shared\Outlet\BelongsToOutlet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A booking of one table for a time window (P4-06, ADR-0005). reserved_at + duration_minutes
 * is the window ReservationService checks for overlap against other active reservations of
 * the same table.
 */
class FnbReservation extends Model
{
    use BelongsToOutlet;

    public const STATUSES = ['booked', 'seated', 'cancelled', 'no_show'];

    /** A reservation blocks its table's time window only while in one of these statuses. */
    public const ACTIVE_STATUSES = ['booked', 'seated'];

    protected $fillable = [
        'outlet_id', 'table_id', 'customer_name', 'phone', 'party_size',
        'reserved_at', 'duration_minutes', 'status',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'party_size' => 'integer',
        'duration_minutes' => 'integer',
    ];

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function endsAt(): Carbon
    {
        return $this->reserved_at->clone()->addMinutes($this->duration_minutes);
    }
}
