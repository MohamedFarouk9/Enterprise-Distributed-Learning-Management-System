# Q&A — Phase 0: Foundation & Monorepo Architecture

> **Index:** [Project Q&A Roadmap](../QA_ROADMAP.md) · **Feature Doc:** [00-foundation.md](../features/00-foundation.md) · **ADR:** [ADR-0001](../adr/0001-modular-monolith-and-hybrid-local-first.md)

---

### Checkpoint Questions

#### Q1. Module Boundaries — `✅ Reviewed`
**Question:** Why forbid direct Eloquent Model imports across `Modules\*` even when both modules live in the same MySQL database and Laravel process?

**Explanation & Analogy:**
Imagine a company where **Finance** and **HR** sit in the same building (the same database). If Finance needs an employee's salary, does a Finance clerk walk into HR's office, open their filing cabinet, and edit HR files directly? No — Finance sends a formal request (**Contract**), and HR responds. Only HR knows the business invariants (who is eligible for a bonus, which fields are confidential), and if HR reorganizes its cabinet, Finance isn't affected.
In code, **sharing one MySQL database is a storage/deployment detail, not an ownership boundary.**

If `Enrollment` imports Catalog's `Course` Eloquent model directly, four things go wrong:
1. **Hidden coupling:** Catalog renames `status` to `state` → Enrollment breaks silently in production.
2. **Bypassing business rules:** Enrollment calls `$course->increment('students_count')` directly → business logic is duplicated in two places and drifts out of sync.
3. **Extraction becomes impossible:** If Catalog ever needs to become a standalone microservice, you must hunt down every `Course::` call across the entire codebase.
4. **Team ownership clashes:** 5 engineers editing the same Eloquent models → constant merge conflicts and regressions.

```mermaid
flowchart LR
    subgraph Enrollment["Modules/Enrollment"]
        EA["EnrollStudent Action"]
    end
    subgraph Catalog["Modules/Catalog"]
        CC["Contracts/CourseCatalog (interface + DTO)"]
        CI["Infrastructure/EloquentCourseCatalog"]
        CM["Domain/Models/Course (Eloquent)"]
        CL["Listener: IncrementStudentsCount"]
    end
    EA -->|"calls interface"| CC
    CC -.->|"bound in CatalogServiceProvider"| CI
    CI --> CM
    EA -->|"dispatches StudentEnrolled event"| CL
    CL --> CM
    EA -->|"FORBIDDEN: use Course model directly"| CM
    linkStyle 5 stroke:#e11d48,stroke-width:2px
```

**Wrong — reaching into another module's internals:**
```php
// Modules/Enrollment/Application/Actions/EnrollStudent.php
use Modules\Catalog\Domain\Models\Course; // FORBIDDEN

$course = Course::findOrFail($courseId);
if ($course->status !== 'published') { /* ... */ }   // Catalog's rule duplicated here
$course->increment('students_count');                // Writing another module's data directly
```

**Right — communicate via Contracts + Domain Events:**
```php
// Modules/Catalog/Contracts/CourseCatalog.php
interface CourseCatalog
{
    public function findPublished(string $courseId): ?CourseSummary; // returns a DTO, never an Eloquent Model
}

// Modules/Catalog/Contracts/CourseSummary.php
final readonly class CourseSummary
{
    public function __construct(public string $id, public string $title, public int $priceCents) {}
}

// Modules/Enrollment/Application/Actions/EnrollStudent.php
final class EnrollStudent
{
    public function __construct(private CourseCatalog $catalog) {}

    public function handle(string $studentId, string $courseId): void
    {
        $course = $this->catalog->findPublished($courseId) ?? throw new CourseNotAvailable();
        // ... create the enrollment row (Enrollment owns this table) ...
        event(new StudentEnrolled($studentId, $course->id)); // Catalog listens & updates its own counter
    }
}
```

**Automated Architecture Guardrail (to add as soon as Module #2 is created in Feature 1):**
```php
arch('enrollment talks to catalog only through contracts')
    ->expect('Modules\Enrollment')
    ->not->toUse([
        'Modules\Catalog\Domain',
        'Modules\Catalog\Application',
        'Modules\Catalog\Infrastructure',
    ]);
```

**Model Answer:**
> Sharing a database and a process is a deployment detail, not an ownership boundary. Each module owns its data *and* the business rules around it. If Enrollment imports Catalog's Eloquent `Course` model, it couples itself to Catalog's table schema (a renamed column breaks it at runtime), it can bypass Catalog's invariants (e.g. writing `students_count` directly), and it makes future extraction to a separate service a codebase-wide rewrite. Instead, modules communicate through a published `Contracts/` interface returning DTOs for synchronous reads, and through domain events for side effects. The implementation behind the interface can change from Eloquent to an HTTP client without touching callers. We enforce this with Pest architecture tests in CI, so the rule doesn't depend on code review discipline.

**Key Takeaway:** Sharing one building doesn't mean opening another department's cabinets — request data through a `Contract`, and let the owner enforce its own rules.

**Gaps in My Answer:** Unfamiliar with the concept initially — learned that data ownership is separate from storage co-location.

---

#### Q2. Correlation ID: strict regex + UUIDv7 vs UUIDv4 — `✅ Reviewed`
**Question:** Why did we validate incoming `X-Request-Id` with a strict regex and generate UUIDv7 instead of trusting any header or using UUIDv4?

**Explanation — Part 1 (Why the strict regex?):**
The `X-Request-Id` header comes from the **client**, meaning any caller can put arbitrary payloads in it — and we write that value into **every log line**. If we trust it blindly, an attacker can:
- **Log forging:** Inject `\n` to fabricate fake log entries that mislead incident responders.
- **Break structured JSON logs** or inject `<script>` payloads into log viewer UIs (e.g., OpenSearch Dashboards).
- **Log bloat / DoS:** Send huge header values that inflate log storage across all pods.

```text
X-Request-Id: abc12345\n[2026-12-08 10:00:00] production.EMERGENCY: Payments DB wiped by admin@lms.com
                      ^ injected newline = forged log entry that looks real
```
Why accept an upstream header at all? So when our Next.js BFF or Real-time Gateway forwards an ID, Laravel continues the **same distributed trace** instead of breaking it. Therefore we accept it **only if it matches a strict whitelist**:
```php
private const string VALID_PATTERN = '/^[A-Za-z0-9._:-]{8,128}$/'; // safe characters only, 8-128 chars
```

**Explanation — Part 2 (UUIDv4 vs UUIDv7):**
Both are 128-bit UUIDs with the same string format; the difference is how their bits are structured:
```text
UUIDv4: 9f1c2e7a-4b3d-4e8f-a1c2-7d9e0b3f5a61   <- 122 random bits, completely unordered
UUIDv7: 0193a4f2-7c1e-7b3d-9a4f-2c8e1d0b6f73
        └────────────┘
        first 48 bits = Unix timestamp in ms   <- remaining bits are random
```
This makes UUIDv7 **time-ordered** (monotonically increasing by creation time), which gives two major wins:
1. **Logs:** Sorting by ID sorts chronologically, and you can extract the exact request timestamp from the ID itself.
2. **Database Primary Keys (InnoDB B-tree):** MySQL InnoDB physically orders table rows by Primary Key in a clustered B-tree:
```text
UUIDv4 (random):       inserts land in random pages -> frequent page splits, fragmented index, cache misses
  [page1: a.. f..] [page2: k.. p..] [page3: t.. z..]   <- random scatter writes

UUIDv7 (time-ordered): inserts always append to the right-most page -> near AUTO_INCREMENT write performance
  [page1: old] [page2: old] [page3: newest <- always append here]
```
That is why Laravel 12+ defaults `HasUuids` to UUIDv7 — and we will use UUIDv7 across our domain tables starting in Feature 1 for consistency.
**Explicit trade-off:** UUIDv7 reveals creation time, so it is great for request/entity IDs, but never use it for secret tokens (password resets, API keys) — use cryptographically random bytes for those.

**Model Answer:**
> The `X-Request-Id` header is client-controlled input that we write into every log line, so it must be treated as untrusted. Without validation, an attacker could inject newlines to forge log entries, break JSON log parsing, inject markup into log viewers, or send oversized values to inflate log storage. We still accept well-formed upstream IDs so a trace started at the BFF or gateway continues end-to-end, but only if they match a strict whitelist (`[A-Za-z0-9._:-]{8,128}`); otherwise we generate our own.
> We generate UUIDv7 rather than UUIDv4 because v7 embeds a 48-bit millisecond timestamp prefix, making IDs time-ordered: logs sort chronologically by ID and the creation time is recoverable. The bigger win is when the same ID type is used as a primary key — sequential inserts append to the end of InnoDB's clustered B-tree instead of causing random page splits like v4. The trade-off is that v7 leaks creation time, so it's not used for secrets.

**Key Takeaway:** Treat any incoming client header as untrusted to block log injection, and prefer UUIDv7 over UUIDv4 so IDs are time-ordered and append cleanly in MySQL B-trees.

**Gaps in My Answer:** Unfamiliar with log injection risks and the B-tree / timestamp difference between UUIDv4 and UUIDv7 — learned both from scratch.

---

#### Q3. What breaks at 100x scale? (20 pods, 50k req/min) — `✅ Reviewed`
**Question:** If we scale Laravel Core to 20 stateless pods behind a load balancer and process 50k req/min, what breaks if `LOG_STACK=single` or `SESSION_DRIVER=file`/`database` is left as default, and why does `json` on `stderr` + Redis solve it?

**Explanation:**
A load balancer routes each request to **any available pod** — there is no guarantee consecutive requests from the same user land on the same pod. Moreover, pods are **ephemeral**: Kubernetes can kill, restart, or scale them down at any second. Anything stored on a **pod's local disk** is therefore fragmented and disposable.

**Failure Mode 1 — `LOG_STACK=single` (`storage/logs/laravel.log` inside each pod):**
- Logs are scattered across 20 containers — debugging one user flow requires checking 20 separate pods.
- When a pod crashes, its local log file **dies with the pod** (often destroying the exact error logs you needed).
- Log files grow until ephemeral pod disk fills up, causing Kubernetes **pod eviction**.

**Failure Mode 2 — `SESSION_DRIVER=file`:**
```mermaid
sequenceDiagram
    participant U as User
    participant LB as Load Balancer
    participant A as Pod A
    participant B as Pod B
    U->>LB: POST /login
    LB->>A: route to Pod A
    A->>A: save session file on Pod A local disk
    A-->>U: logged in
    U->>LB: GET /my-courses
    LB->>B: route to Pod B
    B->>B: look for session file... not found
    B-->>U: 401 — user randomly logged out
```
Enabling sticky sessions as a workaround causes uneven load balancing and still logs everyone out whenever a pod restarts or scales down.

**Failure Mode 3 — `SESSION_DRIVER=database` (the `.env.example` default):**
It works across pods, but at 50,000 req/min (~**833 req/s**), every request performs at least one session read + write (~**1,700 extra queries/s** on the primary MySQL instance, plus periodic garbage-collection `DELETE` sweeps). That steals primary DB IOPS from critical business traffic like enrollments and payments. (The same applies to `CACHE_STORE=database` and `QUEUE_CONNECTION=database`.)

**The Solution:**
```mermaid
flowchart LR
    LB["Load Balancer"] --> P1["Pod 1"]
    LB --> P2["Pod 2"]
    LB --> P3["Pod ...20"]
    P1 -->|"JSON logs to stderr"| FB["Fluent Bit (DaemonSet per node)"]
    P2 -->|"JSON logs to stderr"| FB
    P3 -->|"JSON logs to stderr"| FB
    FB --> OS[("OpenSearch — search by correlation_id")]
    P1 <-->|"sessions / cache"| R[("Redis — shared, in-memory, TTL")]
    P2 <--> R
    P3 <--> R
```
- **`LOG_STACK=json` to `stderr`:** Pods write zero local log files. The container runtime captures `stderr`, and a node-level collector (Fluent Bit) ships structured JSON logs centrally to OpenSearch, instantly filterable by `correlation_id` or `level:error`. If a pod dies, its logs are already shipped.
- **Redis for sessions/cache:** A single **shared**, sub-millisecond in-memory store across all 20 pods with native **TTL** expiration (zero DB garbage-collection queries).

```dotenv
# Production / Kubernetes
LOG_STACK=json
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis   # (RabbitMQ for heavy/reliable jobs starting in Feature 5)
```
> Note: In Feature 1 we will decide whether our API uses stateless tokens or session cookies — either way, the invariant holds: **zero local state on pod disk.**

**Model Answer:**
> Behind a load balancer, any request can hit any pod, and pods are ephemeral — they're killed on scale-down, crashes, and deploys. Anything written to a pod's local disk is therefore fragmented and disposable. With `LOG_STACK=single`, logs are split across 20 containers, lost when a pod dies (often the one that failed), and can fill the disk and trigger eviction. With `SESSION_DRIVER=file`, a user who logs in on pod A has no session on pod B, so they're randomly logged out; sticky sessions only hide this and unbalance load. `SESSION_DRIVER=database` works across pods but adds roughly 1,700 queries/s at 833 req/s (a read and a write per request), stealing primary-DB capacity from business traffic.
> The fix is to make pods truly stateless: write structured JSON logs to stderr so a node-level collector (Fluent Bit) ships them to OpenSearch where they're searchable by `correlation_id`, and move sessions and cache to Redis — a shared, sub-millisecond in-memory store with native TTL expiry.

**Key Takeaway:** Treat every pod like an ephemeral hotel room — leave nothing on local disk; stream JSON logs to `stderr` and keep shared state in Redis.

**Gaps in My Answer:** Unfamiliar initially — learned stateless pod constraints and why local file / primary DB drivers fail under horizontal scale.

---

#### Q4. Why run app code natively but infrastructure in Docker? — `✅ Reviewed`
**Question:** Why do we run Laravel/Next.js natively on Windows but Redis, Kafka, etc. in Docker profiles?

**Explanation & Analogy:**
On Windows, Docker Desktop runs containers inside a Linux VM. Bind-mounting source code from Windows NTFS into a Linux container forces every file read/write across a slow filesystem bridge — making `composer`, `artisan`, and `next dev` dramatically slower and breaking file watchers (hot reload). You edit application code constantly, so it runs natively for instant feedback. By contrast, we never edit Redis, Kafka, or OpenSearch source code — we just talk to them over a TCP port, so Docker is ideal. Compose profiles ensure each engineer starts only the infra needed for their active feature instead of burning RAM on 10 idle containers.

**Model Answer:**
> On Windows, bind-mounting source code into Linux containers goes through a slow filesystem bridge, which hurts Composer, Vite/Next.js dev servers, and file watchers. Application code changes constantly, so we run it natively for the fastest feedback loop. Infrastructure we never edit — Redis, Kafka, OpenSearch — only needs a port, so it runs in Docker. Compose profiles let each engineer start only what their feature needs, keeping RAM usage low. The trade-off is environment drift from production, mitigated by running CI on Linux and containerizing the app services in Feature 21.

**Key Takeaway:** Run frequently edited app code natively for speed; run stateful infrastructure in on-demand Docker profiles to protect local RAM.

**Gaps in My Answer:** — (Bonus mentor question)

---

#### Q5. Why Laravel `Context` instead of `Log::withContext()`? — `✅ Reviewed`
**Question:** Why store the correlation ID in Laravel `Context` instead of just calling `Log::withContext()`?

**Explanation:**
`Log::withContext()` only attaches metadata to logs emitted inside the **current PHP process**. When an HTTP request dispatches a queued job, that job executes later inside a **separate queue worker process** — so `Log::withContext()` metadata is lost and worker logs become orphaned. Laravel `Context` automatically dehydrates into the queued job payload on dispatch and rehydrates inside the worker before the job runs.

```php
// Inside the HTTP request (AssignCorrelationId already ran Context::add('correlation_id', ...))
SendWelcomeEmail::dispatch($user);

// Later, inside a separate queue worker process:
Log::info('Welcome email sent'); // automatically includes the exact same correlation_id
```

**Model Answer:**
> `Log::withContext()` only enriches logs within the current process. When the request dispatches a queued job, that job runs later in a separate worker process, and the correlation ID would be lost. Laravel `Context` is dehydrated into the job payload on dispatch and rehydrated in the worker, so every log line from the job automatically carries the same `correlation_id`. That gives end-to-end traceability across sync and async boundaries without manual plumbing.

**Key Takeaway:** Think of Laravel `Context` as a luggage tag attached to the request — it travels across queued jobs into background workers automatically.

**Gaps in My Answer:** — (Bonus mentor question)

---

#### Q6. Why automate architecture rules instead of relying on code review? — `✅ Reviewed`
**Question:** Why enforce module boundaries with Pest architecture tests and Larastan instead of just code review?

**Explanation:**
Human reviewers get tired, work under deadlines, or skim 40-file PRs — a single `use Modules\Catalog\Domain\Models\Course;` slips past review and silently becomes precedent for the rest of the team. Any architectural rule that isn't enforced mechanically eventually erodes. Pest architecture tests and Larastan fail CI in seconds for every engineer consistently, freeing human reviewers to focus on design, concurrency, and edge cases instead of policing `use` statements.

**Model Answer:**
> Rules that aren't automated eventually erode — reviewers get tired, PRs get large, and a single forbidden import slips through and becomes precedent. Pest architecture tests and Larastan turn architectural decisions into executable checks that fail CI in seconds, consistently, for every engineer. That frees code review to focus on design, correctness, and edge cases rather than policing imports, and it documents the architecture in code that can't drift from reality.

**Key Takeaway:** An unautomated architecture rule is just a wish — let CI guard imports so reviewers can focus on design and correctness.

**Gaps in My Answer:** — (Bonus mentor question)

---

### Interview Questions

#### IQ1. Modular Monolith vs. Microservices from Day 1
- **Question:** Why did you start with a Modular Monolith instead of microservices from day one?
- **Model Answer:**
  - Microservices from day one impose network latency, distributed transactions, operational overhead, and deployment complexity before domain boundaries have stabilized.
  - A Modular Monolith keeps all core transactional domains in a single ACID MySQL database with fast in-process calls while enabling 5 engineers to work in parallel across isolated `Modules/<Domain>/` directories.
  - Because cross-module communication is restricted to `Contracts/` and domain events (enforced by Pest Architecture tests and Larastan), any high-load or scaling-sensitive module (such as Video Processing or Payments) can later be extracted into an independent service without rewriting callers.
- **Key Takeaway:** Microservices on Day 1 add network and distributed-transaction tax before domain boundaries stabilize; a Modular Monolith gives ACID speed today with clean extraction seams (`Contracts/` + Domain Events) for tomorrow.

#### IQ2. End-to-End Request Tracing Across Polyglot Services
- **Question:** How do you trace a single request across Next.js, Laravel, a queue job, and FastAPI?
- **Model Answer:**
  - At the Laravel edge (`AssignCorrelationId` middleware), every request checks `X-Request-Id` against a strict regex whitelist to prevent log injection, preserving valid upstream IDs from Next.js/BFF or generating a time-ordered UUIDv7 otherwise.
  - The ID is stored in Laravel `Context`, which automatically attaches `correlation_id` to every structured JSON log line written to `stderr` and serializes it into dispatched queue job payloads without boilerplate.
  - Outbound HTTP calls, Kafka events, and WebSocket handshakes forward the same `X-Request-Id` header/metadata to Node.js and FastAPI so every hop across the distributed request can be filtered in OpenSearch with a single search query.
- **Key Takeaway:** Validate and assign `X-Request-Id` at the edge, store it in Laravel `Context` so it flows through logs and queued jobs automatically, and propagate it across HTTP/Kafka/WebSocket headers to trace every hop in OpenSearch.
