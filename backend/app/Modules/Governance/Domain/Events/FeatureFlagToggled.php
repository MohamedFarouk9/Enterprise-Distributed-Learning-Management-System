<?php

declare(strict_types=1);

namespace Modules\Governance\Domain\Events;

final readonly class FeatureFlagToggled
{
    public function __construct(
        public string $flagKey,
        public bool $previousState,
        public bool $newState,
        public ?string $actorId = null,
    ) {}
}
