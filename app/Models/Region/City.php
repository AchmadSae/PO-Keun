<?php

namespace App\Models\Region;

use Laravolt\Indonesia\Models\City as BaseModel;

/**
 * Read-only Indonesia region reference data, stored once in the central database
 * (ADR-0002 approved decision 4). Eloquent relations inherit this connection.
 */
class City extends BaseModel
{
    protected $connection = 'central';
}
