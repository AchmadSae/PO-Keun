<?php

namespace App\Models\Region;

use Laravolt\Indonesia\Models\District as BaseModel;

/**
 * Read-only Indonesia region reference data, stored once in the central database
 * (ADR-0002 approved decision 4). Eloquent relations inherit this connection.
 */
class District extends BaseModel
{
    protected $connection = 'central';
}
