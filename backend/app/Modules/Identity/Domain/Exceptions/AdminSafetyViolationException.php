<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Exceptions;

use RuntimeException;

final class AdminSafetyViolationException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function cannotSuspendSelf(): self
    {
        return new self(
            'SELF_SUSPENSION_FORBIDDEN',
            'You cannot suspend your own account.',
        );
    }

    public static function cannotRemoveOwnAdminRole(): self
    {
        return new self(
            'SELF_ADMIN_ROLE_REMOVAL_FORBIDDEN',
            'You cannot remove the administrator role from your own account.',
        );
    }

    public static function lastActiveAdminRequired(): self
    {
        return new self(
            'LAST_ACTIVE_ADMIN_REQUIRED',
            'At least one active administrator must remain on the platform.',
        );
    }
}
