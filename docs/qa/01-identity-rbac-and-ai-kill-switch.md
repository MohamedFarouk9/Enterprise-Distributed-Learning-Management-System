# Q&A — Feature 1: Identity, Granular RBAC & Hierarchical AI Kill-Switch

> **Index:** [Project Q&A Roadmap](../QA_ROADMAP.md) · **Feature Doc:** [01-identity-rbac-and-ai-kill-switch.md](../features/01-identity-rbac-and-ai-kill-switch.md) · **ADR:** [ADR-0002](../adr/0002-identity-rbac-and-feature-flags.md)

---

### Checkpoint Questions

#### Q1. Security & Account Enumeration (`✅ Reviewed`)
**Question:** Why must `LoginUser` verify `Hash::check()` *before* checking `$user->isSuspended()`, and why do we store Sanctum tokens in Next.js `HttpOnly` cookies via a BFF instead of `localStorage`?

- **Explanation & Analogy:**
  - **Account Enumeration:** Imagine a bank vault guard. If an attacker tries random emails and the guard replies *"Yes, that customer exists, and their account is frozen!"*, the attacker just confirmed valid customer emails without knowing a single password. By verifying the password hash **first**, any wrong password (whether the email does not exist, is active, or is suspended) always produces the exact same `401 INVALID_CREDENTIALS` response. Only a caller who already proved they hold the valid password is told `403 ACCOUNT_SUSPENDED`.
  - **`HttpOnly` BFF Cookies vs `localStorage`:** Anything in `localStorage` is readable by any JavaScript running on the page (including malicious third-party scripts or an XSS payload). An `HttpOnly` cookie set by the Next.js Backend-for-Frontend (BFF) is invisible to `document.cookie` and client-side JS; the browser attaches it automatically on same-origin calls to `/api/...`, and the Next.js Route Handler injects the `Authorization: Bearer <token>` header server-side before forwarding to Laravel.

- **Code & Architecture:**
```php
// BAD: leaks account existence + status to anyone guessing emails
if ($user?->isSuspended()) {
    throw new AccountSuspendedException(); // 403 reveals email is real!
}
if ($user === null || ! Hash::check($credentials->password, $user->password)) {
    throw new InvalidCredentialsException();
}

// GOOD (Modules\Identity\Application\Actions\LoginUser):
if ($user === null || ! Hash::check($credentials->password, $user->password)) {
    throw new InvalidCredentialsException(); // Uniform 401 INVALID_CREDENTIALS
}
if ($user->isSuspended()) {
    throw new AccountSuspendedException(); // Only after proving password ownership (403)
}
```

```
[Browser JS] --(no token access; cookie auto-sent)--> [Next.js BFF (/api/auth/*, /api/v1/*)]
                                                              | reads HttpOnly lms_access_token
                                                              v injects Authorization: Bearer ...
                                                     [Laravel Sanctum API]
```

- **Model Answer:**
  - `LoginUser` checks `$user === null || ! Hash::check($credentials->password, $user->password)` first so unauthenticated callers cannot enumerate valid or suspended email addresses via differing HTTP status codes (`401` vs `403`).
  - Storing Sanctum opaque tokens inside `HttpOnly`, `SameSite=Lax` cookies managed by Next.js BFF Route Handlers keeps raw bearer credentials inaccessible to browser JavaScript (neutralizing XSS token theft compared to `localStorage`) while still supporting CSRF-safe same-origin requests and instant server-side revocation.
- **Key Takeaway:** Always validate password ownership before exposing account state, and keep bearer tokens off `localStorage` by terminating auth in an `HttpOnly` BFF layer.
- **Gaps in My Answer:** Asked for a from-scratch explanation; reviewed and documented above.

---

#### Q2. Concurrency & Cache Invalidation (`✅ Reviewed`)
**Question:** How does `lockForUpdate()` on the `admin` role row prevent a concurrent Last-Admin lockout race condition across 20 pods, and why does `CachedPermissionResolver::forgetAll()` bump a version integer instead of running Redis `KEYS *`?

- **Explanation & Analogy:**
  - **Pessimistic Row Lock (`lockForUpdate()`):** Suppose the LMS has 2 admins, Alice and Bob, and 2 requests arrive on different PHP pods at the exact same millisecond—one demoting Alice, one demoting Bob. Without a lock, *both* transactions read `count = 2` active admins, both see `2 > 1`, and both proceed—leaving **0 admins** in the entire system! Locking the single shared `admin` row in the `roles` table inside `DB::transaction()` forces Pod B to wait at the database lock until Pod A commits (making the count drop to `1`), so Pod B reads the fresh state and rejects the demotion.
  - **`O(1)` Version Bump vs `KEYS *`:** Redis is single-threaded for command execution. Running `KEYS lms:identity:perms:*` across 500,000 cached users freezes Redis while scanning every key in memory, causing latency spikes across all pods. Instead, `CachedPermissionResolver` embeds a single version integer into every user's cache key (`lms:identity:perms:v{version}:{userId}`). Bumping `lms:identity:perms:version` from `1` to `2` immediately orphans every `v1:*` entry in `O(1)` time, while old entries expire naturally via TTL.

- **Mermaid Diagram & Code:**
```mermaid
sequenceDiagram
    participant PodA as "Pod A (Demote Alice)"
    participant DB as "MySQL (roles row: admin)"
    participant PodB as "Pod B (Demote Bob)"

    PodA->>DB: "BEGIN + SELECT * FROM roles WHERE slug='admin' FOR UPDATE"
    DB-->>PodA: "Lock acquired"
    PodB->>DB: "BEGIN + SELECT * FROM roles WHERE slug='admin' FOR UPDATE"
    Note over PodB,DB: "Blocked waiting on Pod A row lock"
    PodA->>DB: "Count active admins = 2 -> allow demote -> COMMIT"
    DB-->>PodB: "Lock released -> reads fresh count = 1"
    PodB->>DB: "Count active admins = 1 -> throw CannotRemoveLastAdminException + ROLLBACK"
```

```php
// Modules\Identity\Infrastructure\Auth\CachedPermissionResolver
// Key format: sprintf('lms:identity:perms:v%d:%s', $this->currentVersion(), $userId)
public function forgetAll(): void
{
    $next = $this->currentVersion() + 1; // O(1) global invalidation without KEYS *
    $this->cache->forever(self::VERSION_KEY, $next);
}
```

- **Model Answer:**
  - Locking the singleton `admin` row in `roles` with `lockForUpdate()` inside `DB::transaction()` (used in `SyncUserRoles` and `UpdateUserStatus`) serializes concurrent admin-removal checks across all 20 application pods on a single deterministic lock point, guaranteeing the remaining-admin count can never drop below `1`.
  - Incrementing `lms:identity:perms:version` in `CachedPermissionResolver::forgetAll()` invalidates all users' cached permission sets in `O(1)` constant time without blocking Redis via `KEYS *`, letting stale `v{N}:*` keys expire via TTL.
- **Key Takeaway:** Serialize last-invariant checks on a single parent lock row inside a transaction, and invalidate fan-out user caches in `O(1)` via versioned cache keys.
- **Gaps in My Answer:** Asked for a from-scratch explanation; reviewed and documented above.

---

#### Q3. What breaks at 100x scale? (`✅ Reviewed`)
**Question:** Suppose our LMS grows to 500,000 users and 20,000 concurrent students hitting AI endpoints. What breaks with (a) `ListUsers` using `LIKE '%term%'` on MySQL, and (b) checking `feature_flags` directly against MySQL without fail-closed caching — and how do we fix both?

- **Explanation & Analogy:**
  - **(a) Leading-Wildcard `LIKE '%term%'`:** A MySQL B-Tree index works like a phone book sorted alphabetically from the *first* letter. Searching `LIKE 'ali%'` jumps straight to the `A` section, but `LIKE '%ali%'` forces MySQL to read every single row across 500,000 users (a full table scan), burning CPU and disk I/O under admin search traffic. The long-term fix is offloading full-text/fuzzy user search to an inverted index engine (OpenSearch, introduced in Features 2–3) and using prefix-only or keyset pagination where SQL is needed.
  - **(b) Uncached DB Reads + Fail-Open Risk on AI Endpoints:** At 20,000 concurrent students, querying `feature_flags` in MySQL on every AI request turns a lightweight middleware guard into a DB bottleneck. Even worse, if the cache or DB temporarily errors out and an `ai.*` flag defaulted to *open* (`true`), broken or rate-limit-bypassed AI traffic would slam expensive LLM APIs and cascade into core LMS timeouts. Caching `lms:governance:flags:records` in Redis (`CachedFeatureFlagManager`) drops checks to sub-millisecond reads, and failing **closed** (`! str_starts_with($flagKey, 'ai.')`) returns `503 AI_FEATURE_DISABLED` safely during outages.

- **Diagram:**
```mermaid
flowchart LR
    Req["20,000 Concurrent AI Requests"] --> MW["EnsureFeatureEnabled Middleware"]
    MW --> Cache["CachedFeatureFlagManager (lms:governance:flags:records)"]
    Cache -->|"Flag enabled (< 1ms)"| AI["AI Controller / Service"]
    Cache -->|"Master or child disabled"| Block["503 AI_FEATURE_DISABLED"]
    Cache -->|"Storage error (Throwable) & ai.* flag"| FailClosed["Fail Closed -> 503 AI_FEATURE_DISABLED"]
```

- **Model Answer:**
  - **(a)** `ListUsers` uses `LIKE '%term%'` (`ESCAPE '!'`), whose leading `%` wildcard invalidates standard B-Tree indexes and triggers full table scans at 500k+ rows; fixing this at scale requires syncing user search documents into OpenSearch (inverted index) plus keyset pagination on indexed columns.
  - **(b)** Querying `feature_flags` directly in MySQL on every AI call saturates DB connections at 20k concurrency, while failing open risks runaway LLM cost and cascading failures; fixing this requires caching the flag map in Redis (`CachedFeatureFlagManager`), evaluating the `parent_key` hierarchy in memory, and failing closed (`503 AI_FEATURE_DISABLED`) whenever an `ai.*` flag cannot be safely verified.
- **Key Takeaway:** Never rely on leading-wildcard SQL `LIKE` for large user directories, and keep kill-switch checks in fast shared cache with fail-closed behavior for `ai.*` capabilities.
- **Gaps in My Answer:** Asked for a from-scratch explanation; reviewed and documented above.

---

#### Q4. Next.js BFF Architecture & Server-State Caching (`✅ Reviewed` — Bonus)
**Question:** Why did we replace duplicated auth/API route handlers with a single Catch-All BFF Proxy (`/api/v1/[...path]/route.ts`) and replace `useState + fetch` with TanStack Query (`useQuery` / `useMutation`)?

- **Explanation & Analogy:**
  - **Catch-All BFF Proxy:** Instead of writing dozens of copy-pasted Next.js `route.ts` files for `/api/users`, `/api/roles`, `/api/flags`, etc., one dynamic `[...path]` route handler validates an explicit allowlist (`ALLOWED_PREFIXES`), pulls the `HttpOnly` token (`lms_access_token`) from the server cookie jar, forwards the request to Laravel, and handles `401` refreshes or cookie clearing in one audited place.
  - **TanStack Query (`useQuery` / `useMutation`):** Manual `useState + useEffect + fetch` duplicates loading/error booleans, lacks deduplication, flashes blank tables between pages, and forgets stale-data invalidation after writes. TanStack Query treats API responses as **server state** with automatic caching, `keepPreviousData` smooth pagination, and `invalidateQueries` after mutations.

- **Code Snippet:**
```ts
// frontend/src/features/users/hooks/use-users.ts (conceptual flow)
const usersQuery = useQuery({
  queryKey: queryKeys.users.list(filters),
  queryFn: () => usersApi.list(filters),
  placeholderData: keepPreviousData, // Smooth page transitions without blank table flicker
});

// After changing roles/status via useMutation:
queryClient.invalidateQueries({ queryKey: queryKeys.users.all });
```

- **Model Answer:**
  - A single Catch-All BFF Proxy (`frontend/src/app/api/v1/[...path]/route.ts`) eliminates boilerplate Next.js route duplication, enforces a strict `ALLOWED_PREFIXES` boundary so the proxy cannot become an open SSRF relay, and centralizes `HttpOnly` cookie injection and auth failure handling.
  - TanStack Query replaces fragile `useState + useEffect` boilerplate with declarative query keys, request deduplication, `keepPreviousData` pagination, and automatic cache invalidation (`invalidateQueries`) after mutations.
- **Key Takeaway:** Centralize cookie-to-Bearer forwarding in one allowlisted BFF catch-all proxy, and manage API responses with TanStack Query instead of ad-hoc `useState`.
- **Gaps in My Answer:** — (Bonus mentor question)

---

#### Q5. Big-Data Seeding Performance (`✅ Reviewed` — Bonus)
**Question:** Why did `BigDataSeeder` pre-hash the demo password once and insert 10,000 users in 1,000-row chunks via `DB::table()->insertOrIgnore()` with `Str::uuid7()` instead of calling `User::factory()->count(10000)->create()`?

- **Explanation & Analogy:**
  - **The Bcrypt CPU Bottleneck:** Bcrypt is intentionally slow (~100–250 ms per hash) to defeat brute-force attacks. Calling an Eloquent factory 10,000 times hashes the password 10,000 separate times (~25–40 minutes of pure CPU burn!), fires 10,000 individual `INSERT` round-trips, and dispatches 10,000 model events.
  - **Pre-Hashing + Chunked Bulk Insert + UUIDv7:** Computing `Hash::make('DemoPass#2026')` **once** before the loop, generating time-ordered `Str::uuid7()` primary keys (preventing InnoDB B-Tree page fragmentation), and batching `1,000` rows per `DB::table()->insertOrIgnore()` drops 10,000 users down to **~1.06 seconds** on local MySQL while staying safely idempotent across repeated runs.

- **Code Snippet:**
```php
// Database\Seeders\BigDataSeeder
$hashedPassword = Hash::make('DemoPass#2026'); // Computed once, not 10,000 times

foreach (array_chunk($rows, 1000) as $chunk) {
    DB::table('users')->insertOrIgnore($chunk); // 10 batched queries + UUIDv7 ordering
}
```

- **Model Answer:**
  - Pre-hashing the shared demo password avoids 10,000 redundant bcrypt CPU operations, while chunked `DB::table()->insertOrIgnore()` (1,000 rows per query) eliminates per-row SQL round-trips and Eloquent model hydration overhead—completing 10,000 user inserts in ~1.06 seconds on local MySQL instead of tens of minutes.
  - Using `Str::uuid7()` preserves monotonic time ordering on primary keys so bulk inserts append cleanly to MySQL InnoDB pages without random B-Tree page splits.
- **Key Takeaway:** For high-volume realistic test data, pre-compute expensive password hashes once, batch bulk inserts in chunks, and use monotonic `UUIDv7` keys for InnoDB index locality.
- **Gaps in My Answer:** — (Bonus mentor question)

---

### Interview Questions

#### IQ1. Distributed AI Kill-Switch & Graceful Degradation
- **Question:** How do you design a Global & Per-Feature AI Kill-Switch across a distributed polyglot system (Laravel + FastAPI + Next.js) so the core product degrades gracefully?
- **Model Answer:**
  - Feature flags are stored persistently in MySQL (`feature_flags` with `parent_key` hierarchy) and mirrored into shared cache/Redis (`CachedFeatureFlagManager`) so checks run in `< 1ms` with zero database load on hot endpoints.
  - Evaluating any child capability such as `ai.tutor_chat` walks its `parent_key` chain (`ai.global_enabled`), so flipping the master switch disables every AI feature simultaneously while preserving each child flag's individual configuration for safe recovery.
  - Route middleware (`EnsureFeatureEnabled`) returns a structured `503 AI_FEATURE_DISABLED` response when blocked, and the evaluator **fails closed** for any `ai.*` flag if storage is unreachable, ensuring AI outages never cascade into core LMS workflows (auth, enrollment, playback, payments).
- **Key Takeaway:** Model AI flags hierarchically (`ai.global_enabled` -> child flags), cache them in-memory/Redis for `< 1ms` reads, and fail closed on `ai.*` errors so AI failures stay isolated from core LMS traffic.

#### IQ2. Sanctum Opaque Tokens + Next.js HttpOnly BFF vs. Long-Lived JWTs in `localStorage`
- **Question:** Why use Laravel Sanctum opaque tokens with a Next.js `HttpOnly` BFF for the core API instead of storing pure long-lived JWTs in `localStorage`?
- **Model Answer:**
  - Long-lived JWTs cannot be revoked before expiry without maintaining a server-side denylist, which creates a dangerous security window when an admin suspends an account or downgrades a user's role.
  - Storing any bearer token in `localStorage` exposes it to JavaScript and makes XSS vulnerabilities equivalent to full account takeover.
  - Using Sanctum opaque tokens gives instant single-token or all-device revocation (`$user->tokens()->delete()`), while Next.js BFF Route Handlers keep the token inside `HttpOnly`, `SameSite=Lax` cookies so browser JavaScript never touches raw credentials—reserving short-lived RS256 JWTs strictly for decoupled services like the Node.js WebSocket gateway and FastAPI AI engine.
- **Key Takeaway:** Opaque Sanctum tokens solve instant revocation and `HttpOnly` BFF cookies block XSS token theft, giving stronger security than browser-stored JWTs without hurting horizontal scalability.
