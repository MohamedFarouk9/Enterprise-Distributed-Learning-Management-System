<?php

declare(strict_types=1);

namespace Shared\Outbox;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Context;
use InvalidArgumentException;
use Shared\Http\Middleware\AssignCorrelationId;
use Shared\Outbox\Contracts\OutboxWriter;
use Shared\Outbox\DTOs\OutboxMessageData;
use Shared\Outbox\Enums\OutboxStatus;
use Shared\Outbox\Models\OutboxMessage;

final readonly class DatabaseOutboxWriter implements OutboxWriter
{
    public function enqueue(OutboxMessageData $message): OutboxMessage
    {
        $topic = trim($message->topic);
        $partitionKey = trim($message->partitionKey);
        $eventType = trim($message->eventType);

        if ($topic === '') {
            throw new InvalidArgumentException('Outbox message topic must not be empty.');
        }

        if ($partitionKey === '') {
            throw new InvalidArgumentException('Outbox message partition key must not be empty.');
        }

        if ($eventType === '') {
            throw new InvalidArgumentException('Outbox message event type must not be empty.');
        }

        $headers = $message->headers;

        if (! array_key_exists(AssignCorrelationId::CONTEXT_KEY, $headers)) {
            $correlationId = Context::get(AssignCorrelationId::CONTEXT_KEY);

            if (is_string($correlationId) && trim($correlationId) !== '') {
                $headers[AssignCorrelationId::CONTEXT_KEY] = $correlationId;
            }
        }

        return OutboxMessage::query()->create([
            'topic' => $topic,
            'partition_key' => $partitionKey,
            'event_type' => $eventType,
            'payload' => $message->payload,
            'headers' => $headers === [] ? null : $headers,
            'status' => OutboxStatus::Pending,
            'attempts' => 0,
            'available_at' => $message->availableAt ?? CarbonImmutable::now(),
        ]);
    }
}
