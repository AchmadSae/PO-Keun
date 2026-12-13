<?php

namespace App\Domain\Core\Sales\Models;

use App\Domain\Shared\Outlet\BelongsToOutlet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Profit extends Model
{
    use BelongsToOutlet, HasFactory;

    /**
     * fillable
     *
     * @var array
     */
    protected $fillable = [
        'outlet_id',
        'transaction_id', 'total',
    ];

    /**
     * transaction
     *
     * @return void
     */
    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * createdAt
     */
    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => Carbon::parse($value)->format('d-M-Y H:i:s'),
        );
    }
}
