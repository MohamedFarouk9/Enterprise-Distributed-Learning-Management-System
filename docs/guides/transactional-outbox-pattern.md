# Transactional Outbox Pattern — Practical Guide

> **Related ADR:** [ADR-0003: Immutable Audit Logging Pipeline](../adr/0003-immutable-audit-logging-pipeline.md) · **Code:** `backend/app/Shared/Outbox/`

---

## 1. TL;DR

The **Transactional Outbox Pattern** guarantees that a database write and the event describing it **either both happen or neither happens**—even when Kafka, RabbitMQ, or your app crashes mid-request.

Instead of publishing directly to Kafka inside your HTTP request, you write the event into an **`outbox_messages` table inside the exact same MySQL transaction** as your business data. A separate background worker (**Relay**) later reads pending rows and reliably forwards them to Kafka.

**Real-world analogy (the bank cashier):**
Imagine a bank cashier who must (1) update your account balance and (2) mail you a paper receipt.
- If the cashier updates your balance and walks to the post office, they might faint on the way—your balance changed, **but no receipt is ever sent**.
- If the cashier mails the receipt first and the balance update fails—**you received a receipt for a transfer that never happened**.
- **The Outbox fix:** The cashier writes the balance update **and** drops the receipt into the **Outbox tray on the same desk** inside one atomic move. A dedicated mailroom courier picks up everything from the tray and ships it reliably.

---

## 2. The Problem It Solves: The Dual-Write Bug

When a service updates two independent systems—**MySQL** and **Kafka**—inside one HTTP request, you have a **Dual-Write** problem. You cannot wrap MySQL and Kafka inside a single ACID database transaction.

### Naive (Broken) Code

```php
// BAD: Two independent systems — one can succeed while the other fails!
public function suspendUser(User $user): void
{
    DB::transaction(function () use ($user): void {
        $user->update(['status' => 'suspended']);
    });

    // If Kafka is unreachable or PHP crashes right here -> EVENT LOST FOREVER!
    $this->kafka->publish('lms.audit.events.v1', [
        'action' => 'identity.user.suspended',
        'target_user_id' => $user->id,
    ]);
}
```

Flipping the order (publishing to Kafka *before* the DB transaction) does **not** fix it either:

```mermaid
sequenceDiagram
    participant App as "Laravel Action"
    participant DB as "MySQL"
    participant Kafka as "Kafka"

    Note over App,Kafka: "Failure Mode A: Lost Event (DB first)"
    App->>DB: "COMMIT (user suspended)"
    DB-->>App: "OK"
    App->>Kafka: "Publish audit event"
    Kafka--xApp: "Timeout / Broker Down!"
    Note over DB,Kafka: "MySQL = suspended, Audit Log = MISSING"

    Note over App,Kafka: "Failure Mode B: Phantom Event (Kafka first)"
    App->>Kafka: "Publish audit event"
    Kafka-->>App: "OK"
    App->>DB: "COMMIT (user suspended)"
    DB--xApp: "Deadlock / ROLLBACK!"
    Note over DB,Kafka: "MySQL = active, Audit Log = LIES (says suspended)"
```

Why not use Two-Phase Commit (2PC / XA)?
- Kafka and MySQL do not share a native 2PC coordinator.
- 2PC adds severe lock contention, latency, and coordinator single points of failure.

---

## 3. How the Transactional Outbox Pattern Works

We turn a fragile distributed dual-write into **one local ACID MySQL transaction** plus **one asynchronous reliable forwarder**:

```mermaid
flowchart LR
    Req["HTTP Request (e.g. Suspend User)"] --> TX["Single MySQL DB::transaction()"]
    subgraph MySQL["MySQL (Atomic ACID Boundary)"]
        TX --> Biz["UPDATE users SET status = 'suspended'"]
        TX --> Audit["INSERT INTO audit_events (...)"]
        TX --> Outbox["INSERT INTO outbox_messages (status='pending')"]
    end
    Outbox --> Relay["outbox-relay (services/stream-worker)"]
    Relay -->|"FOR UPDATE SKIP LOCKED"| Kafka["Kafka (lms.audit.events.v1)"]
    Relay -->|"On ACK: status = 'published'"| Outbox
    Relay -->|"Max retries exceeded"| DLQ["Kafka DLQ (lms.audit.events.dlq.v1)"]
    Kafka --> Consumer["audit-indexer Consumer"]
    Consumer -->|"Idempotent _bulk (_id = event.id)"| OS["OpenSearch (lms-audit-events-v1)"]
```

### Step-by-Step Lifecycle
1. **Atomic Write:** Inside `DB::transaction()`, the action writes:
   - the business change (`users`, `user_role`, `feature_flags`, etc.),
   - the `audit_events` row (for governance/security actions), and
   - the `outbox_messages` row (`status = 'pending'`).
   - If *anything* throws an exception, MySQL rolls back **all three** together.
2. **Polling with `SKIP LOCKED`:** The background `outbox-relay` worker wakes up periodically and claims due pending rows using `SELECT ... FOR UPDATE SKIP LOCKED`.
3. **Publish to Kafka:** The relay sends each message to its `topic`, keyed by `partition_key` so events for the same entity stay ordered.
4. **Acknowledge or Retry:**
   - On Kafka ACK -> update `status = 'published'`, `published_at = NOW()`.
   - On transient failure -> increment `attempts`, push `available_at` forward (exponential backoff), save `last_error`.
   - On repeated/poison-pill failure -> route to DLQ (`lms.audit.events.dlq.v1`) and mark `status = 'failed'`.
5. **Idempotent Consumption:** Downstream consumers (like `audit-indexer`) write to OpenSearch using deterministic `_id = event.id` and commit the Kafka offset only after OpenSearch acknowledges the batch.

---

## 4. Walkthrough of Our Actual Implementation (`Shared\Outbox`)

Every piece we created in **Feature 2, Step 1** maps directly to the architecture above:

| File | Responsibility |
| :--- | :--- |
| `backend/database/migrations/2026_12_25_000100_create_outbox_messages_table.php` | Defines the `outbox_messages` schema and relay polling indexes. |
| `backend/app/Shared/Outbox/Enums/OutboxStatus.php` | Typed lifecycle states: `pending`, `processing`, `published`, `failed`. |
| `backend/app/Shared/Outbox/DTOs/OutboxMessageData.php` | Immutable input payload passed by domain actions (`topic`, `partitionKey`, `eventType`, `payload`, `headers`, `availableAt`). |
| `backend/app/Shared/Outbox/Models/OutboxMessage.php` | Eloquent model (UUID key, casts, and FIFO `scopePendingReady()` query scope). |
| `backend/app/Shared/Outbox/Contracts/OutboxWriter.php` | Public interface that modules depend on (easy to swap or mock). |
| `backend/app/Shared/Outbox/DatabaseOutboxWriter.php` | Validates required fields, auto-propagates `correlation_id` from Laravel `Context`, and inserts the `pending` row. |
| `backend/app/Providers/AppServiceProvider.php` | Binds `OutboxWriter::class` -> `DatabaseOutboxWriter::class` as a singleton. |
| `backend/tests/Feature/Shared/OutboxWriterTest.php` | Verifies UUID generation, `correlation_id` propagation, rollback atomicity, input validation, and FIFO `pendingReady` ordering. |

### Why Each Column in `outbox_messages` Exists

| Column | Purpose |
| :--- | :--- |
| `id` (`UUID` primary) | Globally unique event identifier; becomes the deterministic `_id` in OpenSearch for idempotency. |
| `topic` (`varchar(120)`) | Destination Kafka topic (e.g. `lms.audit.events.v1`, `lms.catalog.courses.v1`). |
| `partition_key` (`varchar(120)`) | Kafka routing key (e.g. `user:<uuid>`) guaranteeing ordered delivery per entity. |
| `event_type` (`varchar(120)`) | Machine-readable event name (e.g. `identity.status.changed`). |
| `payload` (`json`) | Serialized event body sent to Kafka. |
| `headers` (`json`, nullable) | Tracing metadata such as `correlation_id` and `source` (auto-populated from `Context`). |
| `status` (`varchar(20)`) | Current state (`pending`, `processing`, `published`, `failed`). |
| `attempts` (`smallint unsigned`) | Retry counter for exponential backoff and DLQ cutoff. |
| `available_at` (`timestamp`) | Earliest time the relay may pick up this row (used for delayed retries). |
| `published_at` (`timestamp`, nullable) | Audit timestamp recording when Kafka acknowledged the message. |
| `last_error` (`text`, nullable) | Last failure reason for debugging stuck/failed relays. |

### Why Those Two Indexes Exist
- **`outbox_poll_idx (status, available_at, created_at)`:** Matches the exact relay query (`WHERE status = 'pending' AND available_at <= NOW() ORDER BY created_at, id`). Without this composite index, polling turns into a full table scan as the table grows.
- **`outbox_topic_status_idx (topic, status)`:** Speeds up operational monitoring queries such as *"how many pending or failed events exist for `lms.audit.events.v1`?"*.

### Concrete Usage Example (Inside a Module Action)

```php
// Conceptual wiring inside UpdateUserStatus (Feature 2, Step 3)
DB::transaction(function () use ($actor, $target, $newStatus, $outboxWriter): void {
    $previousStatus = $target->status;
    $target->update(['status' => $newStatus]);

    if ($newStatus === UserStatus::Suspended) {
        $target->tokens()->delete();
    }

    // Same MySQL transaction: if anything throws below, the suspension ALSO rolls back.
    $outboxWriter->enqueue(new OutboxMessageData(
        topic: 'lms.audit.events.v1',
        partitionKey: "user:{$target->id}",
        eventType: 'identity.status.changed',
        payload: [
            'actor_id' => $actor->id,
            'target_user_id' => $target->id,
            'previous_status' => $previousStatus->value,
            'new_status' => $newStatus->value,
        ],
    ));
});
```

Notice what `DatabaseOutboxWriter` also handles for free: it reads `correlation_id` from Laravel `Context` (set by `AssignCorrelationId` middleware) and writes it into `headers.correlation_id`, keeping distributed tracing connected from the browser request -> Laravel -> MySQL -> Kafka -> OpenSearch.

---

## 5. How This Pattern Helps Across Our Entire LMS

Because `Shared\Outbox` lives inside `backend/app/Shared/Outbox/` (and never imports anything from `Modules\*`, enforced by `ModularMonolithTest.php`), **every future module reuses the exact same table and contract**:

| Feature | MySQL Mutation | Kafka Topic | Downstream Consumer |
| :--- | :--- | :--- | :--- |
| **Feature 2:** Immutable Audit Logs | `audit_events` + RBAC / Flag updates | `lms.audit.events.v1` | `audit-indexer` -> OpenSearch `lms-audit-events-v1` |
| **Feature 3:** Course Catalog Search | `courses` created/updated/published | `lms.catalog.courses.v1` | Search indexer -> OpenSearch catalog index |
| **Feature 6:** Enrollment & Progress | `enrollments` / completion milestones | `lms.learning.events.v1` | Analytics & certificate triggers |
| **Feature 12:** Certificates | Course completion reached | `lms.certificates.events.v1` | Python Lambda (LocalStack) PDF generator |
| **Feature 13:** Skill Graph | Course skills / prerequisites edited | `lms.graph.sync.v1` | Neo4j Cypher graph sync worker |

---

## 6. Production Edge Cases & Trade-Offs

### At-Least-Once Delivery (Why Consumers Must Be Idempotent)
What happens if the relay successfully sends a message to Kafka, **and crashes 1 millisecond before executing `UPDATE outbox_messages SET status = 'published'`**?
When the relay restarts, the row is still `pending`, so it publishes the message **a second time**.
- The Outbox pattern guarantees **at-least-once delivery**, *not* exactly-once network delivery.
- Therefore, every consumer must be **idempotent**: in Feature 2, OpenSearch uses `_id = event.id`, so indexing the same event twice overwrites the identical document safely with zero duplicates.

### Horizontal Scaling with `FOR UPDATE SKIP LOCKED`
Running 3 replicas of `outbox-relay` simultaneously could cause duplicate polling unless rows are locked. MySQL 8 supports `SKIP LOCKED`: Replica B automatically skips rows locked by Replica A and grabs the next pending batch immediately—zero blocking, linear throughput scaling.

### Keeping Entity Events Ordered
Using `partition_key` (e.g., `user:<uuid>`) ensures Kafka hashes all events for the same user into the **same partition**, preventing `user.reactivated` from accidentally being processed before `user.suspended`.

### Poison Pills, Backoff & DLQ
If a malformed message fails repeatedly, blindly retrying every second stalls the relay queue. `attempts` + `available_at` push failing rows into the future (exponential backoff), and once max attempts are hit, the message moves to `lms.audit.events.dlq.v1` and is marked `failed` so healthy traffic keeps flowing.

### Table Cleanup (Preventing Bloat)
Over months, `published` rows accumulate. In production, run a scheduled cleanup job deleting (or archiving) `published` rows older than 7–14 days, or partition `outbox_messages` by day/week so table maintenance stays instant.

### Polling Outbox vs. CDC (Debezium)
| Approach | Pros | Cons | When to Use |
| :--- | :--- | :--- | :--- |
| **Polling Relay (our choice now)** | Simple, zero extra infra, easy to debug on Windows/Docker, full retry/DLQ control in TypeScript. | Small polling latency (~100–500 ms), extra SELECT load on MySQL under extreme QPS. | MVP through high production scale (thousands of events/min). |
| **Log-Based CDC (Debezium)** | Sub-50 ms latency, reads MySQL binlog directly (near-zero polling queries). | Requires Kafka Connect + Debezium + binlog ops maturity. | Hyper-scale (10k+ outbox writes/sec). |

---

## 7. When NOT to Use the Outbox Pattern

- **Pure read operations:** No DB mutation means nothing to synchronize.
- **High-frequency fire-and-forget telemetry:** E.g., video progress heartbeats every 5 seconds from 50,000 students (Feature 6)—writing every heartbeat to MySQL just to put it in Kafka destroys database write capacity. Stream those directly to Kafka instead.
- **Ephemeral UI hints:** Typing indicators or online presence in chat (Feature 10) belong in Redis Pub/Sub / Socket.io, not a durable MySQL outbox.

---

## 8. 30-Second Senior/Staff Interview Answer

> "To prevent the dual-write problem between MySQL and Kafka—where a DB commit succeeds and a Kafka publish fails, or vice versa—we use the Transactional Outbox Pattern. Every state mutation writes its domain event into an `outbox_messages` table inside the exact same ACID MySQL transaction. A stateless Node.js relay worker polls due rows using `FOR UPDATE SKIP LOCKED`, publishes them to Kafka keyed by `partition_key` for per-entity ordering, and routes unrecoverable failures to a DLQ after exponential backoff. Because outbox guarantees at-least-once delivery, downstream consumers like our OpenSearch indexer stay idempotent using deterministic `_id = event.id` upserts."
