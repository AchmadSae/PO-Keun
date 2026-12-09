<?php

namespace App\Domain\Fnb\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Table extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'qr_uuid', 'capacity', 'location', 'status',
    ];

    public function sessions()
    {
        return $this->hasMany(TableSession::class);
    }
}
