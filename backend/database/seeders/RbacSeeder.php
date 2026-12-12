<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Contracts\PermissionResolver;
use Modules\Identity\Domain\Enums\PermissionSlug;
use Modules\Identity\Domain\Enums\RoleSlug;
use Modules\Identity\Domain\Models\Permission;
use Modules\Identity\Domain\Models\Role;

class RbacSeeder extends Seeder
{
    /**
     * Seed canonical roles and granular permissions idempotently.
     */
    public function run(): void
    {
        /** @var array<string, string> $permissionIdsBySlug */
        $permissionIdsBySlug = [];

        foreach (PermissionSlug::cases() as $permissionCase) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $permissionCase->value],
                [
                    'name' => $permissionCase->label(),
                    'module' => $permissionCase->module(),
                ],
            );

            $permissionIdsBySlug[$permissionCase->value] = (string) $permission->getKey();
        }

        foreach (RoleSlug::cases() as $roleCase) {
            $role = Role::query()->updateOrCreate(
                ['slug' => $roleCase->value],
                [
                    'name' => $roleCase->label(),
                    'description' => $roleCase->description(),
                ],
            );

            $permissionIds = array_map(
                static fn (PermissionSlug $perm): string => $permissionIdsBySlug[$perm->value],
                $roleCase->defaultPermissions(),
            );

            $role->permissions()->sync($permissionIds);
        }

        app(PermissionResolver::class)->forgetAll();
    }
}
