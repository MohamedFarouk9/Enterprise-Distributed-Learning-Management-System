<?php

declare(strict_types=1);

namespace Modules\Governance\Contracts;

final readonly class FeatureFlagState
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public ?string $description,
        public bool $isEnabled,
        public bool $effectiveEnabled,
        public ?string $parentKey,
        public ?string $updatedBy,
        public ?string $updatedAt,
    ) {}

    /**
     * @return array{
     *     id: string,
     *     key: string,
     *     name: string,
     *     description: ?string,
     *     is_enabled: bool,
     *     effective_enabled: bool,
     *     parent_key: ?string,
     *     updated_by: ?string,
     *     updated_at: ?string,
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'is_enabled' => $this->isEnabled,
            'effective_enabled' => $this->effectiveEnabled,
            'parent_key' => $this->parentKey,
            'updated_by' => $this->updatedBy,
            'updated_at' => $this->updatedAt,
        ];
    }
}
