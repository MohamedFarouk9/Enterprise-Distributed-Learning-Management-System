<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Actions;

use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Models\User;

final readonly class GetAuthenticatedProfile
{
    public function __construct(
        private PermissionResolver $permissionResolver,
    ) {}

    /**
     * @return array{user: User, roles: list<string>, permissions: list<string>}
     */
    public function handle(User $user): array
    {
        // loadMissing:Loads the roles relationship if it hasn't been loaded yet.
        $user->loadMissing('roles');

        /** @var list<string> $roles */
        $roles = $user->roles
            ->pluck('slug')
            ->map(static fn (mixed $slug): string => (string) $slug)
            ->values()
            ->all();

        return [
            'user' => $user,
            'roles' => $roles,
            'permissions' => $this->permissionResolver->permissionsForUser((string) $user->getKey()),
        ];
    }
}
