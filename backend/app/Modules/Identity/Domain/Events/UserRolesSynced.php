<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Events;

final readonly class UserRolesSynced
{
    /**
     * @param  list<string>  $previousRoles
     * @param  list<string>  $newRoles
     */
    public function __construct(
        public string $actorId,
        public string $targetUserId,
        public array $previousRoles,
        public array $newRoles,
    ) {}
}
