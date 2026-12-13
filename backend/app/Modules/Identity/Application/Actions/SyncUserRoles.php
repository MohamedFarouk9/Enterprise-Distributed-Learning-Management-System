<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Events\UserRolesSynced;
use Modules\Identity\Domain\Exceptions\AdminSafetyViolationException;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

final readonly class SyncUserRoles
{
    public function __construct(
        private PermissionResolver $permissionResolver,
    ) {}

    /**
     * @param  list<string>  $roleSlugs
     */
    public function handle(User $actor, User $target, array $roleSlugs): User
    {
        $normalizedSlugs = array_values(array_unique(array_map(
            static fn (string $slug): string => strtolower(trim($slug)),
            $roleSlugs,
        )));
        sort($normalizedSlugs);

        $outcome = DB::transaction(function () use ($actor, $target, $normalizedSlugs): array {
            // Serialize concurrent admin demotions/suspensions by locking the admin role row.
            Role::query()
                ->where('slug', RoleSlug::Admin->value)
                ->lockForUpdate()
                ->first();

            $target->refresh();
            $target->load('roles');

            /** @var list<string> $previousRoles */
            $previousRoles = $target->roles
                ->pluck('slug')
                ->map(static fn (mixed $slug): string => (string) $slug)
                ->sort()
                ->values()
                ->all();

            $isRemovingAdmin = in_array(RoleSlug::Admin->value, $previousRoles, true)
                && ! in_array(RoleSlug::Admin->value, $normalizedSlugs, true);

            if ($isRemovingAdmin) {
                if ((string) $actor->getKey() === (string) $target->getKey()) {
                    throw AdminSafetyViolationException::cannotRemoveOwnAdminRole();
                }

                if ($target->status === UserStatus::Active) {
                    $remainingActiveAdmins = User::query()
                        ->where('status', UserStatus::Active)
                        ->whereKeyNot($target->getKey())
                        ->whereHas('roles', static function (Builder $query): void {
                            $query->where('roles.slug', RoleSlug::Admin->value);
                        })
                        ->count();

                    if ($remainingActiveAdmins < 1) {
                        throw AdminSafetyViolationException::lastActiveAdminRequired();
                    }
                }
            }

            $roleIds = Role::query()
                ->whereIn('slug', $normalizedSlugs)
                ->pluck('id')
                ->all();

            $target->roles()->sync($roleIds);
            $target->load([
                'roles' => static function (BelongsToMany $query): void {
                    /** @var BelongsToMany<Role, User> $query */
                    $query->orderBy('slug');
                },
            ]);

            $this->permissionResolver->forgetUser((string) $target->getKey());

            /** @var list<string> $currentRoles */
            $currentRoles = $target->roles
                ->pluck('slug')
                ->map(static fn (mixed $slug): string => (string) $slug)
                ->sort()
                ->values()
                ->all();

            return [
                'user' => $target,
                'previous' => $previousRoles,
                'current' => $currentRoles,
            ];
        });

        if ($outcome['previous'] !== $outcome['current']) {
            event(new UserRolesSynced(
                actorId: (string) $actor->getKey(),
                targetUserId: (string) $outcome['user']->getKey(),
                previousRoles: $outcome['previous'],
                newRoles: $outcome['current'],
            ));
        }

        return $outcome['user'];
    }
}
