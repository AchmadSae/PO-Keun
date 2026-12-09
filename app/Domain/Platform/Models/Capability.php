<?php

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class Capability extends Model
{
    use CentralConnection;

    protected $fillable = ['code', 'name', 'vertical', 'config_schema', 'active'];

    protected $casts = [
        'config_schema' => 'array',
        'active' => 'boolean',
    ];
}
