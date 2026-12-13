<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Events;

use Modules\Identity\Domain\Enums\UserStatus;

final readonly class UserStatusChanged
{
    public function __construct(
        public string $actorId,
        public string $targetUserId,
        public UserStatus $previousStatus,
        public UserStatus $newStatus,
    ) {}
}
