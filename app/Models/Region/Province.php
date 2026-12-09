<?php

namespace App\Models\Region;

use Laravolt\Indonesia\Models\Province as BaseModel;

/**
 * Read-only Indonesia region reference data, stored once in the central database
 * (ADR-0002 approved decision 4). Eloquent relations inherit this connection.
 */
class Province extends BaseModel
{
    protected $connection = 'central';
}
