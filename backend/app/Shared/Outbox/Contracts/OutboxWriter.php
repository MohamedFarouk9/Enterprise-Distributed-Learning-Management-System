<?php

declare(strict_types=1);

namespace Shared\Outbox\Contracts;

use Shared\Outbox\DTOs\OutboxMessageData;
use Shared\Outbox\Models\OutboxMessage;

interface OutboxWriter
{
    public function enqueue(OutboxMessageData $message): OutboxMessage;
}
