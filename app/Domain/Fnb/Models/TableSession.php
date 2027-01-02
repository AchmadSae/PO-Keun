<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TableSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'table_id', 'session_uuid', 'status', 'customer_meta', 'expires_at',
    ];

    protected $casts = [
        'customer_meta' => 'array',
        'expires_at' => 'datetime',
    ];

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** No longer usable for the menu or checkout: closed, or its time is up. */
    public function isUnusable(): bool
    {
        return $this->status === 'closed' || $this->isExpired();
    }

    /** Whether a checkout may still be placed. */
    public function acceptsOrders(): bool
    {
        return in_array($this->status, ['ordering', 'waiting_payment'], true);
    }
}
