<?php

namespace App\Models\Region;

use Laravolt\Indonesia\Models\Village as BaseModel;

/**
 * Read-only Indonesia region reference data, stored once in the central database
 * (ADR-0002 approved decision 4). Eloquent relations inherit this connection.
 */
class Village extends BaseModel
{
    protected $connection = 'central';
}
