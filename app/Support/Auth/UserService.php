<?php

namespace App\Support\Auth;

use App\Domain\Core\Audit\Services\AuditLogService;
use App\Domain\Shared\Capabilities\PlanLimits;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** The users of the store, managed from the dashboard and /api/v1 with the same limits and audit events. */
class UserService
{
    public function __construct(
        private readonly AccessGuard $guard,
        private readonly AuditLogService $auditLogService,
        private readonly PlanLimits $planLimits
    ) {}

    /**
     * @param  array{name: string, email: string, password: string}  $data
     * @param  string[]  $roles
     * @param  string  $field  the input field of the roles, for a refusal
     */
    public function create(User $actor, array $data, array $roles, ?UploadedFile $avatar, string $field): User
    {
        // The plan caps the number of users (`limits.users`, P6-03); existing users are never removed.
        $this->planLimits->ensureWithin('users', User::query()->count(), 'pengguna', 'email');
        $this->guard->ensureCanAssign($actor, $roles, $field);

        $user = DB::transaction(function () use ($data, $roles, $avatar) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => bcrypt($data['password']),
                'avatar' => $avatar?->store('avatars', 'public') ?: null,
            ]);
            $user->assignRole($roles);

            return $user;
        });

        $this->auditLogService->log(
            event: 'user.created',
            module: 'users',
            auditable: $user,
            description: 'Pengguna baru dibuat.',
            after: $this->payload($user, $roles, $avatar !== null),
        );

        return $user;
    }

    /**
     * @param  array{name: string, email: string, password?: ?string}  $data
     * @param  string[]  $roles
     */
    public function update(User $actor, User $user, array $data, array $roles, ?UploadedFile $avatar, string $field): User
    {
        $this->guard->denySuperAdminUser($actor, $user);

        $beforeRoles = $user->roles()->pluck('name')->all();
        $before = $this->payload($user, $beforeRoles, false);
        $this->guard->ensureCanAssign($actor, array_values(array_diff($roles, $beforeRoles)), $field);

        DB::transaction(function () use ($user, $data, $roles, $avatar, $field) {
            if (! in_array(AccessGuard::SUPER_ADMIN, $roles, true)) {
                $this->guard->ensureSuperAdminRemains([$user->id], $field);
            }

            $changes = ['name' => $data['name'], 'email' => $data['email']];
            if (filled($data['password'] ?? null)) {
                $changes['password'] = bcrypt($data['password']);
            }
            if ($avatar) {
                if ($old = $user->getRawOriginal('avatar')) {
                    Storage::disk('public')->delete($old);
                }
                $changes['avatar'] = $avatar->store('avatars', 'public');
            }

            $user->update($changes);
            $user->syncRoles($roles);
        });

        $this->auditLogService->log(
            event: 'user.updated',
            module: 'users',
            auditable: $user,
            description: 'Data pengguna diperbarui.',
            before: $before,
            after: $this->payload($user->fresh(), $roles, $avatar !== null),
        );

        if (collect($beforeRoles)->sort()->values()->all() !== collect($roles)->sort()->values()->all()) {
            $this->auditLogService->log(
                event: 'user.role_changed',
                module: 'users',
                auditable: $user,
                description: 'Role pengguna diperbarui.',
                before: ['roles' => $beforeRoles],
                after: ['roles' => $roles],
            );
        }

        return $user;
    }

    /**
     * All of them or, when one may not be deleted, none.
     *
     * @param  int[]  $ids
     */
    public function delete(User $actor, array $ids, string $field = 'user'): void
    {
        $users = User::query()->with('roles')->whereIn('id', $ids)->get();
        $users->each(fn (User $user) => $this->guard->denySuperAdminUser($actor, $user));

        DB::transaction(function () use ($users, $field) {
            $this->ensureDeletable($users->modelKeys(), $field);

            foreach ($users as $user) {
                $this->auditLogService->log(
                    event: 'user.deleted',
                    module: 'users',
                    auditable: $user,
                    description: 'Pengguna dihapus.',
                    before: $this->payload($user, $user->roles->pluck('name')->all(), false),
                );
                // One by one: the model event also removes the role assignments.
                $user->delete();
            }
        });
    }

    /**
     * Sales refer to their cashier, and a deleted user would take their shifts along.
     *
     * @param  int[]  $ids
     */
    public function ensureDeletable(array $ids, string $field): void
    {
        $this->guard->ensureSuperAdminRemains($ids, $field);

        $withHistory = User::query()->whereKey($ids)
            ->where(fn ($query) => $query
                ->whereExists(fn ($sales) => $sales->selectRaw('1')->from('transactions')->whereColumn('transactions.cashier_id', 'users.id'))
                ->orWhereExists(fn ($shifts) => $shifts->selectRaw('1')->from('cashier_shifts')
                    ->where(fn ($either) => $either->whereColumn('cashier_shifts.user_id', 'users.id')->orWhereColumn('cashier_shifts.opened_by', 'users.id'))))
            ->orderBy('name')->pluck('name');

        if ($withHistory->isNotEmpty()) {
            throw ValidationException::withMessages([
                $field => 'Pengguna yang punya transaksi atau shift tidak bisa dihapus: '.$withHistory->implode(', ').'. Ganti peran atau password-nya untuk mencabut akses.',
            ]);
        }
    }

    private function payload(User $user, array $roles, bool $avatarChanged): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'avatar_changed' => $avatarChanged,
            'roles' => array_values($roles),
        ];
    }
}
