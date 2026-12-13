<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Enums\UserStatus;
use Modules\Identity\Domain\Events\UserStatusChanged;
use Modules\Identity\Domain\Exceptions\AdminSafetyViolationException;
use Modules\Identity\Domain\Models\Role;
use Modules\Identity\Domain\Models\User;

final readonly class UpdateUserStatus
{
    public function __construct(
        private PermissionResolver $permissionResolver,
    ) {}

    public function handle(User $actor, User $target, UserStatus $newStatus): User
    {
        if ($newStatus === UserStatus::Suspended && (string) $actor->getKey() === (string) $target->getKey()) {
            throw AdminSafetyViolationException::cannotSuspendSelf();
        }

        /** @var array{user: User, previous: UserStatus, current: UserStatus} $outcome */
        $outcome = DB::transaction(function () use ($target, $newStatus): array {
            if ($newStatus === UserStatus::Suspended) {
                Role::query()
                    ->where('slug', RoleSlug::Admin->value)
                    ->lockForUpdate()
                    ->first();
            }

            $target->refresh();
            $target->load('roles');

            $previousStatus = $target->status;

            if (
                $newStatus === UserStatus::Suspended
                && $previousStatus === UserStatus::Active
                && $target->hasRole(RoleSlug::Admin)
            ) {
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

            if ($previousStatus !== $newStatus) {
                $target->update(['status' => $newStatus]);
            }

            if ($newStatus === UserStatus::Suspended) {
                $target->tokens()->delete();
            }

            $this->permissionResolver->forgetUser((string) $target->getKey());

            return [
                'user' => $target,
                'previous' => $previousStatus,
                'current' => $newStatus,
            ];
        });

        if ($outcome['previous'] !== $outcome['current']) {
            event(new UserStatusChanged(
                actorId: (string) $actor->getKey(),
                targetUserId: (string) $outcome['user']->getKey(),
                previousStatus: $outcome['previous'],
                newStatus: $outcome['current'],
            ));
        }

        return $outcome['user'];
    }
}
