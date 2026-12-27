<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Table extends Model
{
    use BelongsToOutlet, HasFactory;

    /** Default status: the table is in use and its QR opens a session. */
    public const STATUS_AVAILABLE = 'available';

    /** Deactivated (P6-11): the QR no longer opens a session. */
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'outlet_id', 'name', 'slug', 'qr_uuid', 'capacity', 'location', 'status',
    ];

    public function sessions()
    {
        return $this->hasMany(TableSession::class);
    }

    public function isActive(): bool
    {
        return $this->status !== self::STATUS_INACTIVE;
    }
}
