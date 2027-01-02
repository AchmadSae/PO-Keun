<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Nobody gives away more access than they have (#150). Managing users or roles is a permission of
 * its own, so without these rules it would be a way to become super-admin.
 */
class AccessGuard
{
    public const SUPER_ADMIN = 'super-admin';

    /** super-admin passes every permission in code, so changing or deleting the role would lock the admin out. */
    public function denySuperAdminRole(Role $role): void
    {
        abort_if($role->name === self::SUPER_ADMIN, 403, 'Peran super-admin tidak dapat diubah atau dihapus.');
    }

    public function denySuperAdminUser(User $actor, User $user): void
    {
        abort_if($user->isSuperAdmin() && ! $actor->isSuperAdmin(), 403, 'Hanya super-admin yang dapat mengubah atau menghapus super-admin.');
    }

    /** @param string[] $added role names the user does not have yet */
    public function ensureCanAssign(User $actor, array $added, string $field): void
    {
        if ($actor->isSuperAdmin() || $added === []) {
            return;
        }

        if (in_array(self::SUPER_ADMIN, $added, true)) {
            throw ValidationException::withMessages([$field => 'Hanya super-admin yang dapat memberi peran super-admin.']);
        }

        $roles = Role::query()->where('guard_name', 'web')->whereIn('name', $added)->with('permissions:id,name')->get();
        $this->ensureCanGrant($actor, $roles->flatMap->permissions->pluck('name')->unique(), $field);
    }

    /** @param Collection<int, string> $added permission names that are new for the role or the user */
    public function ensureCanGrant(User $actor, Collection $added, string $field): void
    {
        if ($actor->isSuperAdmin()) {
            return;
        }

        $missing = $added->diff($actor->getAllPermissions()->pluck('name'))->sort()->values();

        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => 'Anda tidak bisa memberi izin yang tidak Anda miliki: '.$missing->take(5)->implode(', ').($missing->count() > 5 ? ', dan lainnya.' : '.'),
            ]);
        }
    }

    /**
     * At least one super-admin stays when these users lose the role. Call inside a transaction:
     * the lock keeps two super-admins from removing each other at the same time.
     *
     * @param  int[]  $userIds
     */
    public function ensureSuperAdminRemains(array $userIds, string $field): void
    {
        $role = Role::query()->where('name', self::SUPER_ADMIN)->where('guard_name', 'web')->lockForUpdate()->first();
        if (! $role) {
            return;
        }

        $holders = $role->users()->pluck('users.id');

        if ($holders->intersect($userIds)->isNotEmpty() && $holders->diff($userIds)->isEmpty()) {
            throw ValidationException::withMessages([$field => 'Super-admin terakhir tidak bisa dihapus atau diturunkan.']);
        }
    }
}
