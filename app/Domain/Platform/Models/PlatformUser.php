<?php

namespace App\Domain\Platform\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Platform operator. Authenticates on the `platform` guard only (TEN-005). */
class PlatformUser extends Authenticatable
{
    use CentralConnection;

    protected $fillable = ['name', 'email', 'password', 'role', 'status', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
