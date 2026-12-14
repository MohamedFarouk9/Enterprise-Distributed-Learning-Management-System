<?php

declare(strict_types=1);

namespace Modules\Governance\Domain\Exceptions;

use RuntimeException;

final class FeatureFlagNotFoundException extends RuntimeException
{
    public static function forKey(string $key): self
    {
        return new self("Feature flag [{$key}] was not found.");
    }
}
