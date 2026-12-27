# ADR-0003: Immutable Audit Logging Pipeline (Transactional Outbox -> Kafka -> OpenSearch)

- **Status:** Accepted
- **Date:** 2026-12-24
- **Deciders:** Principal Architect & Engineering Team (5 Engineers)
- **Scope:** Feature 2 — `Shared\Outbox`, `Modules\Governance`, `Modules\Identity`, `services/stream-worker`, `frontend/`

---

## Context

Feature 2 builds a compliance-grade, tamper-evident, full-text-searchable Audit Logging Pipeline for sensitive security and governance mutations (role assignments, account suspensions, auth lifecycle events, and AI kill-switch toggles).

We must satisfy four engineering constraints simultaneously:
1. **Zero dual-write data loss:** A business mutation in MySQL must never succeed without recording its audit event—and a rolled-back mutation must never emit a phantom audit event to Kafka.
2. **True immutability & tamper detection:** Even a privileged developer or compromised app credential must not be able to silently modify or delete historical audit records.
3. **Windows Hybrid Local-First reliability:** Our local PHP runtime lacks native `ext-rdkafka` / `librdkafka.dll`, and PHP-FPM request processes are poorly suited for long-lived Kafka consumer groups.
4. **High-speed Admin forensics without hurting MySQL:** Searching millions of audit events by actor, entity, correlation ID, action, date range, or free text must run on OpenSearch—never via full-table `LIKE '%term%'` scans on the transactional MySQL database.

---

## Decisions

### 1. Reusable Transactional Outbox (`Shared\Outbox`) + Immutable Ledger (`Modules\Governance`)
- We introduce two distinct tables with clean ownership boundaries:
  - **`outbox_messages` (`Shared\Outbox`):** Generic, reusable transactional outbox for reliable async event streaming across the platform (also reused in Feature 3 Course Indexing, Feature 6 Progress Tracking, and Feature 13 Neo4j Sync). Stores `id` (`UUIDv7`), `topic`, `partition_key`, `event_type`, `payload` (JSON), `status` (`pending` / `processing` / `published` / `failed`), `attempts`, `available_at`, `published_at`, `last_error`, and timestamps.
  - **`audit_events` (`Modules\Governance`):** Strictly append-only compliance ledger storing `id` (`UUIDv7`), `sequence_no`, `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `correlation_id`, `ip_address`, `user_agent`, `before_state` (JSON), `after_state` (JSON), `metadata` (JSON), `prev_hash`, `entry_hash`, and `occurred_at`.
- **Single ACID transaction:** Actions (`SyncUserRoles`, `UpdateUserStatus`, `CachedFeatureFlagManager::toggle()`, and auth actions) record the `audit_events` row and the `outbox_messages` row **inside the exact same MySQL transaction** as the domain mutation.
- **Strict module boundary:** `Modules\Identity` calls only `Modules\Governance\Contracts\AuditRecorder` and `AuditEventInput` (permitted by `ModularMonolithTest.php`), never `Modules\Governance\Domain` or `Infrastructure`.

### 2. Defense-in-Depth Immutability & Tamper-Evident SHA-256 Hash Chain
- **Application guard:** The `AuditEvent` Eloquent model blocks `updating` and `deleting` operations and throws `ImmutableAuditRecordException`.
- **Database guard:** MySQL `BEFORE UPDATE` and `BEFORE DELETE` triggers on `audit_events` unconditionally reject mutations with `SQLSTATE '45000'`.
- **Cryptographic hash chain:** A single-row state table `audit_chain_state` locked with `lockForUpdate()` serializes monotonic `sequence_no` allocation and reads `prev_hash` to compute `entry_hash = SHA-256(canonical_json(record_without_entry_hash))` *after* `AuditPayloadSanitizer` redacts sensitive fields (passwords, tokens, secrets, API keys).
- **Explicit scope boundary:** The single-row `audit_chain_state` lock is intentionally scoped **only** to low-to-medium-frequency security and governance mutations (RBAC changes, suspensions, kill-switch toggles, auth lifecycle events). It must **never** be used on high-frequency telemetry streams such as video progress heartbeats (Feature 6), which bypass the hash chain and stream straight to Kafka.

### 3. Decoupled Node.js + TypeScript Stream Worker (`services/stream-worker`)
- Rather than fighting fragile native `php-rdkafka` builds on Windows, we introduce a lightweight, stateless Node.js + TypeScript service (`services/stream-worker`) using pure JS/TS `kafkajs`, `mysql2`, and OpenSearch HTTP `_bulk`:
  - **`outbox-relay`:** Polls pending `outbox_messages` batches using `FOR UPDATE SKIP LOCKED` (safe across multiple horizontal worker replicas), publishes to Kafka topic **`lms.audit.events.v1`** keyed by `partition_key` (preserving per-entity event ordering), applies exponential backoff on transient failures, and routes unrecoverable poison-pill messages to **`lms.audit.events.dlq.v1`**.
  - **`audit-indexer`:** Runs in Kafka consumer group **`lms-audit-indexer-v1`**, batches consumed events, executes idempotent OpenSearch `_bulk` upserts into **`lms-audit-events-v1`** using deterministic `_id = event.id`, and commits Kafka offsets **only after** OpenSearch acknowledges the batch (at-least-once delivery with idempotent writes).

### 4. Explicit OpenSearch Index Mapping & Graceful MySQL Fallback
- We define an explicit mapping for **`lms-audit-events-v1`**:
  - `keyword` fields for exact filters/aggregations (`id`, `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `correlation_id`, `ip_address`, `prev_hash`, `entry_hash`).
  - `date` for `occurred_at`.
  - `text` for consolidated `search_text` free-text lookup.
  - **`enabled: false`** on `before_state`, `after_state`, and `metadata` to store arbitrary diff payloads for retrieval without triggering dynamic mapping explosion.
  - Production lifecycle note: migrate to OpenSearch Data Streams with Index State Management (ISM) rollover/retention policies (hot -> warm -> cold/S3 snapshot) before production launch.
- **`FallbackAuditLogSearcher`:** Queries OpenSearch first for fast full-text and faceted Admin searches, and transparently falls back to indexed MySQL `audit_events` queries if OpenSearch is unreachable—surfacing `meta.source: "opensearch" | "mysql_fallback"` so operators always know which backend served the response.

---

## Consequences

### Positive
- **Zero lost or phantom audit logs:** Transactional Outbox guarantees atomicity between domain mutations and queued stream events.
- **Verifiable tamper resistance:** Application guards + MySQL triggers + SHA-256 hash chain expose even out-of-band DBA tampering via `POST /api/v1/governance/audit-logs/verify-chain`.
- **Clean horizontal scalability & replayability:** Multiple `outbox-relay` instances cooperate safely via `SKIP LOCKED`, Kafka retains replayable ordered event history, and `audit-indexer` can rebuild OpenSearch from scratch idempotently using `_id = event.id`.
- **Frictionless local dev on Windows:** Pure TypeScript `kafkajs` eliminates native C/DLL build failures, and `FallbackAuditLogSearcher` keeps Admin tooling usable even when the `search` Docker profile is stopped.

### Trade-Offs & Risks
- **`audit_chain_state` write serialization ceiling:** Locking one row per audited mutation caps throughput for the hash-chained ledger; mitigate by keeping transactions ultra-short and excluding high-volume non-governance telemetry from `audit_events`.
- **Eventual consistency lag:** There is a small window (typically milliseconds to a few seconds) between a MySQL commit and its visibility in OpenSearch; Admin UI displays `meta.source` and supports direct single-record inspection.
- **Operational surface area:** Adds one new service (`services/stream-worker`) and two Kafka topics (`lms.audit.events.v1`, `lms.audit.events.dlq.v1`) requiring health checks, lag monitoring, and DLQ replay tooling (covered in Feature 20 observability).
