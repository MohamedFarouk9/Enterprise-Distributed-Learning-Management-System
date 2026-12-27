<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Shared\Http\Middleware\AssignCorrelationId;
use Shared\Outbox\Contracts\OutboxWriter;
use Shared\Outbox\DTOs\OutboxMessageData;
use Shared\Outbox\Enums\OutboxStatus;
use Shared\Outbox\Models\OutboxMessage;

uses(RefreshDatabase::class);

it('enqueues a pending outbox message with UUIDv7, payload, and explicit headers', function (): void {
    $writer = app(OutboxWriter::class);

    $message = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'user:01950000-0000-7000-8000-000000000001',
        eventType: 'identity.roles.synced',
        payload: ['target_user_id' => '01950000-0000-7000-8000-000000000001', 'new_roles' => ['instructor']],
        headers: ['source' => 'laravel-core'],
    ));

    expect(Str::isUuid($message->id))->toBeTrue()
        ->and($message->status)->toBe(OutboxStatus::Pending)
        ->and($message->attempts)->toBe(0)
        ->and($message->headers)->toMatchArray(['source' => 'laravel-core']);

    $this->assertDatabaseHas('outbox_messages', [
        'id' => $message->id,
        'topic' => 'lms.audit.events.v1',
        'partition_key' => 'user:01950000-0000-7000-8000-000000000001',
        'event_type' => 'identity.roles.synced',
        'status' => 'pending',
        'attempts' => 0,
    ]);
});

it('automatically propagates correlation_id from Laravel Context without overwriting explicit headers', function (): void {
    $writer = app(OutboxWriter::class);
    $contextCorrelationId = (string) Str::uuid7();

    Context::add(AssignCorrelationId::CONTEXT_KEY, $contextCorrelationId);

    $propagated = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'flag:ai.global_enabled',
        eventType: 'governance.flag.toggled',
        payload: ['key' => 'ai.global_enabled', 'new_state' => false],
    ));

    $explicit = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'flag:ai.global_enabled',
        eventType: 'governance.flag.toggled',
        payload: ['key' => 'ai.global_enabled', 'new_state' => true],
        headers: ['correlation_id' => 'custom-corr-id-01'],
    ));

    expect($propagated->headers)->toBe(['correlation_id' => $contextCorrelationId])
        ->and($explicit->headers)->toBe(['correlation_id' => 'custom-corr-id-01']);
});

it('rolls back outbox messages atomically when the enclosing database transaction fails', function (): void {
    $writer = app(OutboxWriter::class);

    try {
        DB::transaction(function () use ($writer): void {
            $writer->enqueue(new OutboxMessageData(
                topic: 'lms.audit.events.v1',
                partitionKey: 'user:rollback-test',
                eventType: 'identity.status.changed',
                payload: ['status' => 'suspended'],
            ));

            throw new RuntimeException('Simulated domain failure');
        });
    } catch (RuntimeException) {
        // Expected rollback trigger.
    }

    expect(OutboxMessage::query()->count())->toBe(0);
});

it('persists outbox messages atomically when the enclosing database transaction commits', function (): void {
    $writer = app(OutboxWriter::class);

    $message = DB::transaction(fn (): OutboxMessage => $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'user:commit-test',
        eventType: 'identity.status.changed',
        payload: ['status' => 'active'],
    )));

    $this->assertDatabaseHas('outbox_messages', [
        'id' => $message->id,
        'status' => 'pending',
    ]);
});

it('rejects blank topic, partition key, or event type', function (string $topic, string $partitionKey, string $eventType): void {
    $writer = app(OutboxWriter::class);

    expect(fn (): OutboxMessage => $writer->enqueue(new OutboxMessageData(
        topic: $topic,
        partitionKey: $partitionKey,
        eventType: $eventType,
        payload: ['test' => true],
    )))->toThrow(InvalidArgumentException::class);
})->with([
    'empty topic' => ['', 'user:1', 'test.event'],
    'whitespace topic' => ['   ', 'user:1', 'test.event'],
    'empty partition key' => ['lms.audit.events.v1', '', 'test.event'],
    'whitespace partition key' => ['lms.audit.events.v1', '   ', 'test.event'],
    'empty event type' => ['lms.audit.events.v1', 'user:1', ''],
    'whitespace event type' => ['lms.audit.events.v1', 'user:1', '   '],
]);

it('pendingReady scope returns only due pending messages in FIFO order', function (): void {
    $writer = app(OutboxWriter::class);
    $now = CarbonImmutable::parse('2026-12-25 12:00:00');

    $laterDue = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'entity:2',
        eventType: 'test.later',
        payload: ['seq' => 2],
        availableAt: $now->subMinute(),
    ));
    DB::table('outbox_messages')->where('id', $laterDue->id)->update([
        'created_at' => $now->subSeconds(10)->toDateTimeString(),
    ]);

    $earlierDue = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'entity:1',
        eventType: 'test.earlier',
        payload: ['seq' => 1],
        availableAt: $now->subMinutes(2),
    ));
    DB::table('outbox_messages')->where('id', $earlierDue->id)->update([
        'created_at' => $now->subSeconds(20)->toDateTimeString(),
    ]);

    $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'entity:3',
        eventType: 'test.future',
        payload: ['seq' => 3],
        availableAt: $now->addMinutes(5),
    ));

    $published = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'entity:4',
        eventType: 'test.published',
        payload: ['seq' => 4],
        availableAt: $now->subMinute(),
    ));
    $published->update(['status' => OutboxStatus::Published, 'published_at' => $now]);

    $failed = $writer->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: 'entity:5',
        eventType: 'test.failed',
        payload: ['seq' => 5],
        availableAt: $now->subMinute(),
    ));
    $failed->update(['status' => OutboxStatus::Failed, 'last_error' => 'Broker rejected payload']);

    $readyIds = OutboxMessage::query()->pendingReady($now)->pluck('id')->all();

    expect($readyIds)->toBe([$earlierDue->id, $laterDue->id]);
});
