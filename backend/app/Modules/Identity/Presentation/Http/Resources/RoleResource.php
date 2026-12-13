<?php

declare(strict_types=1);

namespace Modules\Identity\Presentation\Http\Resources;

use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;

final readonly class RoleResource
{
    /**
     * @return array{
     *     id: string,
     *     slug: string,
     *     name: string,
     *     description: ?string,
     *     permissions: list<array{slug: string, name: string, module: string}>,
     * }
     */
    public static function make(Role $role): array
    {
        /** @var list<array{slug: string, name: string, module: string}> $permissions */
        $permissions = $role->permissions
            ->map(static fn (Permission $permission): array => [
                'slug' => $permission->slug,
                'name' => $permission->name,
                'module' => $permission->module,
            ])
            ->values()
            ->all();

        return [
            'id' => (string) $role->getKey(),
            'slug' => $role->slug,
            'name' => $role->name,
            'description' => $role->description,
            'permissions' => $permissions,
        ];
    }
}
