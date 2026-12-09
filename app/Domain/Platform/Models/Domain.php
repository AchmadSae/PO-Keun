<?php

namespace App\Domain\Platform\Models;

use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

/** Host → tenant mapping in the central database. */
class Domain extends BaseDomain
{
    protected $casts = [
        'is_primary' => 'boolean',
    ];
}
