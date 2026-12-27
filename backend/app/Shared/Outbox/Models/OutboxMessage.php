<?php

declare(strict_types=1);

namespace Shared\Outbox\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Shared\Outbox\Enums\OutboxStatus;

/**
 * Reusable transactional outbox record for reliable async event streaming.
 *
 * @property string $id
 * @property string $topic
 * @property string $partition_key
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property array<string, string>|null $headers
 * @property OutboxStatus $status
 * @property int $attempts
 * @property CarbonImmutable $available_at
 * @property CarbonImmutable|null $published_at
 * @property string|null $last_error
 */
#[Fillable([
    'topic',
    'partition_key',
    'event_type',
    'payload',
    'headers',
    'status',
    'attempts',
    'available_at',
    'published_at',
    'last_error',
])]
class OutboxMessage extends Model
{
    use HasUuids;

    protected $table = 'outbox_messages';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => OutboxStatus::Pending->value,
        'attempts' => 0,
    ];

    /**
     * Scope to pending messages ready for relay in deterministic FIFO order.
     *
     * @param  Builder<self>  $query
     */
    public function scopePendingReady(Builder $query, ?CarbonImmutable $asOf = null): void
    {
        $query
            ->where('status', OutboxStatus::Pending->value)
            ->where('available_at', '<=', $asOf ?? CarbonImmutable::now())
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'headers' => 'array',
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'available_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
        ];
    }
}
