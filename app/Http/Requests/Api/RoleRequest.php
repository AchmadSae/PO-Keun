<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\RoleRequest as DashboardRoleRequest;

/** The rules of the dashboard form, with the field name of /api/v1. */
class RoleRequest extends DashboardRoleRequest
{
    protected string $field = 'permissions';
}
