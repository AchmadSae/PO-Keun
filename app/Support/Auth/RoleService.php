<?php

namespace App\Support\Auth;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** The roles of the store, managed from the dashboard and /api/v1 with the same rules and audit events. */
class RoleService
{
    public function __construct(
        private readonly AccessGuard $guard,
        private readonly AuditLogService $auditLogService
    ) {}

    /**
     * @param  Collection<int, Permission>  $permissions
     * @param  string  $field  the input field of the permissions, for a refusal
     */
    public function create(User $actor, string $name, Collection $permissions, string $field): Role
    {
        $this->guard->ensureCanGrant($actor, $permissions->pluck('name'), $field);

        $role = DB::transaction(fn () => Role::create(['name' => $name])->givePermissionTo($permissions));

        $this->auditLogService->log(
            event: 'role.created',
            module: 'roles',
            auditable: $role,
            description: 'Role baru dibuat.',
            after: ['name' => $role->name, 'permissions' => $this->auditLogService->permissionNames($permissions)],
        );

        return $role;
    }

    /** @param Collection<int, Permission> $permissions */
    public function update(User $actor, Role $role, string $name, Collection $permissions, string $field): Role
    {
        $this->guard->denySuperAdminRole($role);

        $beforeName = $role->name;
        $before = $role->permissions()->pluck('name');
        // Permissions the role already has may stay, also when the actor does not have them.
        $this->guard->ensureCanGrant($actor, $permissions->pluck('name')->diff($before), $field);

        DB::transaction(function () use ($role, $name, $permissions) {
            $role->update(['name' => $name]);
            $role->syncPermissions($permissions);
        });

        $after = $this->auditLogService->permissionNames($permissions);

        $this->auditLogService->log(
            event: 'role.updated',
            module: 'roles',
            auditable: $role,
            description: 'Role diperbarui.',
            before: ['name' => $beforeName, 'permissions' => $before->all()],
            after: ['name' => $role->name, 'permissions' => $after],
        );

        if ($before->sort()->values()->all() !== collect($after)->sort()->values()->all()) {
            $this->auditLogService->log(
                event: 'role.permission_changed',
                module: 'roles',
                auditable: $role,
                description: 'Permission role diperbarui.',
                before: ['permissions' => $before->all()],
                after: ['permissions' => $after],
            );
        }

        return $role;
    }

    public function delete(Role $role): void
    {
        $this->guard->denySuperAdminRole($role);

        $users = $role->users()->count();
        if ($users > 0) {
            throw ValidationException::withMessages([
                'role' => "Peran ini masih dipakai {$users} pengguna. Ganti peran mereka dulu.",
            ]);
        }

        $before = ['name' => $role->name, 'permissions' => $role->permissions()->pluck('name')->all()];
        $role->delete();

        $this->auditLogService->log(
            event: 'role.deleted',
            module: 'roles',
            auditable: $role,
            description: 'Role dihapus.',
            before: $before,
        );
    }
}
