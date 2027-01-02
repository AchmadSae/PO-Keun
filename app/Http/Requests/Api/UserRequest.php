<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\UserRequest as DashboardUserRequest;

/** The rules of the dashboard form, with the field name of /api/v1. */
class UserRequest extends DashboardUserRequest
{
    protected string $field = 'roles';
}
