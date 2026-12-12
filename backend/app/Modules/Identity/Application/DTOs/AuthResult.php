<?php

declare(strict_types=1);

namespace Modules\Identity\Application\DTOs;

use Modules\Identity\Domain\Models\User;

final readonly class AuthResult
{
    /**
     * @param  list<string>  $roles
     * @param  list<string>  $permissions
     */
    public function __construct(
        public User $user,
        public string $plainTextToken,
        public array $roles,
        public array $permissions,
    ) {}
}
