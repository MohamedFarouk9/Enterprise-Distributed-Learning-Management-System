<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Resources;

use Modules\Identity\Domain\Models\User;

final readonly class AuthenticatedUserResource
{
    /**
     * @param  list<string>  $roles
     * @param  list<string>  $permissions
     * @return array{
     *     id: string,
     *     name: string,
     *     email: string,
     *     status: string,
     *     roles: list<string>,
     *     permissions: list<string>,
     *     created_at: ?string,
     * }
     */
    public static function make(User $user, array $roles, array $permissions): array
    {
        return [
            'id' => (string) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status->value,
            'roles' => $roles,
            'permissions' => $permissions,
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
