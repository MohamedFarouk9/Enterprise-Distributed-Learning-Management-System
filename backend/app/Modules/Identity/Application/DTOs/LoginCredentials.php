<?php

declare(strict_types=1);

namespace Modules\Identity\Application\DTOs;

final readonly class LoginCredentials
{
    public function __construct(
        public string $email,
        public string $password,
        public string $deviceName = 'web',
    ) {}
}
