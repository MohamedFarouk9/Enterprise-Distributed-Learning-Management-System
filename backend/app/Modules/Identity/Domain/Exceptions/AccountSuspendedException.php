<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Exceptions;

use RuntimeException;

final class AccountSuspendedException extends RuntimeException
{
    public function __construct(string $message = 'Your account has been suspended.')
    {
        parent::__construct($message);
    }
}
