# Q&A — Feature 1: Identity, Granular RBAC & Hierarchical AI Kill-Switch

> **Index:** [Project Q&A Roadmap](../QA_ROADMAP.md) · **Feature Doc:** [01-identity-rbac-and-ai-kill-switch.md](../features/01-identity-rbac-and-ai-kill-switch.md) · **ADR:** [ADR-0002](../adr/0002-identity-rbac-and-feature-flags.md)

---

### Checkpoint Questions

#### Q1. Security & Account Enumeration (`⏳ Awaiting answer`)
**Question:** Why must `LoginUser` verify `Hash::check()` *before* checking `$user->isSuspended()`, and why do we store Sanctum tokens in Next.js `HttpOnly` cookies via a BFF instead of `localStorage`?
- **Model Answer:** _Filled after you answer (or ask me to explain from scratch)._
- **Key Takeaway:** _Filled after you review._
- **Gaps in My Answer:** _Filled after you answer._

#### Q2. Concurrency & Cache Invalidation (`⏳ Awaiting answer`)
**Question:** How does `lockForUpdate()` on the `admin` role row prevent a concurrent Last-Admin lockout race condition across 20 pods, and why does `CachedPermissionResolver::forgetAll()` bump a version integer instead of running Redis `KEYS *`?
- **Model Answer:** _Filled after you answer (or ask me to explain from scratch)._
- **Key Takeaway:** _Filled after you review._
- **Gaps in My Answer:** _Filled after you answer._

#### Q3. What breaks at 100x scale? (`⏳ Awaiting answer`)
**Question:** Suppose our LMS grows to 500,000 users and 20,000 concurrent students hitting AI endpoints. What breaks with (a) `ListUsers` using `LIKE '%term%'` on MySQL, and (b) checking `feature_flags` directly against MySQL without fail-closed caching — and how do we fix both?
- **Model Answer:** _Filled after you answer (or ask me to explain from scratch)._
- **Key Takeaway:** _Filled after you review._
- **Gaps in My Answer:** _Filled after you answer._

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
