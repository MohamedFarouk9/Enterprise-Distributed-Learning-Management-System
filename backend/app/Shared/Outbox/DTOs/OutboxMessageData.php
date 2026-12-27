<?php

declare(strict_types=1);

namespace Shared\Outbox\DTOs;

use Carbon\CarbonImmutable;

final readonly class OutboxMessageData
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $topic,
        public string $partitionKey,
        public string $eventType,
        public array $payload,
        public array $headers = [],
        public ?CarbonImmutable $availableAt = null,
    ) {}
}
