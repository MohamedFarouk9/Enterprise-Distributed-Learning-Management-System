<?php

declare(strict_types=1);

namespace Modules\Governance\Contracts;

use Modules\Governance\Domain\Enums\FeatureFlagKey;

interface FeatureFlagManager
{
    public function isEnabled(FeatureFlagKey|string $key): bool;

    /**
     * @return list<FeatureFlagState>
     */
    public function all(): array;

    public function toggle(string $key, bool $enabled, ?string $actorId = null): FeatureFlagState;

    public function warmCache(): void;
}
