<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface PermissionResolver
{
    /**
     * @return list<string>
     */
    public function permissionsForUser(string $userId): array;

    public function userHasPermission(string $userId, string $permission): bool;

    public function forgetUser(string $userId): void;

    public function forgetAll(): void;
}
