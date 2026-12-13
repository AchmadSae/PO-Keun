<?php

namespace App\Domain\Fnb\Models;

use App\Domain\Shared\Outlet\BelongsToOutlet;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Table extends Model
{
    use BelongsToOutlet, HasFactory;

    protected $fillable = [
        'outlet_id', 'name', 'slug', 'qr_uuid', 'capacity', 'location', 'status',
    ];

    public function sessions()
    {
        return $this->hasMany(TableSession::class);
    }
}
