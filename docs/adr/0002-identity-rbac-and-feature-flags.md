# ADR-0002: Identity, Granular RBAC, Hybrid Auth & Hierarchical AI Kill-Switch

- **Status:** Accepted
- **Date:** 2026-12-10
- **Deciders:** Principal Architect & Engineering Team (5 Engineers)
- **Scope:** Feature 1 — `Modules\Identity`, `Modules\Governance`, `frontend/`

---

## Context

Feature 1 establishes the security and governance foundation for all downstream LMS features (Course Authoring, Video Streaming, Payments, Real-time Chat, and the AI Engine). We need:
1. Stateless, horizontally scalable authentication for both the **Laravel Core API** and **decoupled polyglot services** (`services/realtime-gateway`, `services/ai-service`).
2. XSS-resistant token handling in the **Next.js 16** frontend without storing raw bearer tokens in `localStorage`.
3. Granular Role-Based Access Control (RBAC) across `Student`, `Instructor`, and `Admin` roles without breaking Modular Monolith boundaries.
4. A **Global & Per-Feature AI Kill-Switch** that lets Admins shut down all AI capabilities—or individual AI features—in `< 1ms` with graceful degradation across Laravel, Node.js, and FastAPI.

---

## Decisions

### 1. Split Identity and Feature Flags into Two Bounded Modules (`Modules\Identity` + `Modules\Governance`)
- **`Modules\Identity`** owns users (`UUIDv7` primary keys, account status), API tokens, roles, and permissions.
- **`Modules\Governance`** owns feature flags and the hierarchical Global & Per-Feature AI Kill-Switch.
- Both modules follow the 6-folder DDD-lite blueprint (`Contracts/`, `Domain/`, `Application/`, `Infrastructure/`, `Presentation/`, `Providers/`).
- Cross-module isolation is enforced immediately via **Pest 5 Architecture Tests**: `Modules\Governance` may never import `Modules\Identity\Domain` or `Infrastructure` (and vice versa) — cross-module communication happens strictly via `Contracts/` interfaces/DTOs and domain events. No cross-module database foreign keys are created (`feature_flags.updated_by` stores a nullable UUID, not a FK constraint to `users`).

### 2. Hybrid Authentication (Laravel Sanctum + Short-Lived RS256 Service JWTs) + Next.js HttpOnly BFF
- **Core REST API (`/api/v1/*`):** Uses **Laravel Sanctum** hashed opaque tokens (`personal_access_tokens`) so logout, account suspension, and role downgrades can revoke access **immediately** without waiting for JWT expiry.
- **Decoupled Services (`realtime-gateway`, `ai-service`):** Identity will mint short-lived (**15-minute**) **RS256 asymmetric JWTs** signed with a private key. Downstream services verify signatures locally using only the RSA public key — zero shared symmetric secrets and zero per-frame HTTP callbacks back to Laravel.
- **Next.js 16 Frontend (`frontend/`):** Uses **BFF Route Handlers (`/api/auth/*`)** that store the Sanctum token inside an **`HttpOnly`, `SameSite=Lax`, `Secure` (in prod) cookie**. Client-side JavaScript never reads or persists raw bearer tokens in `localStorage` or `sessionStorage`, eliminating token theft via XSS.

### 3. Custom Lean UUIDv7 RBAC Inside `Modules\Identity` (Over `spatie/laravel-permission`)
- We implement 4 lean, UUIDv7-keyed tables inside `Modules\Identity`: `roles`, `permissions`, `role_permission`, and `user_role`.
- Roles (`RoleEnum`: `student`, `instructor`, `admin`) group permissions, while authorization checks **always** check typed `PermissionEnum` strings (`domain.action`, e.g. `courses.publish`, `governance.flags.toggle`) — never hardcoded role names.
- Permissions are wired into Laravel's native `Gate::before` and cached per user in Redis (`lms:identity:perms:{userId}`), with immediate cache invalidation whenever a user's roles change.
- **Rationale:** Preserves strict `Modules\Identity\Domain` encapsulation, avoids third-party Laravel 13 package lag or global `App\Models` leakage, and keeps every query and index 100% explicit.

### 4. Hierarchical Fail-Safe AI Kill-Switch (`Modules\Governance`) Backed by MySQL + Redis
- Table `feature_flags`: `id` (UUIDv7), `key` (unique string), `name`, `description`, `is_enabled` (bool), `parent_key` (nullable string), `updated_by` (nullable UUID), `timestamps`.
- **Hierarchical evaluation:** Evaluating `ai.tutor_chat` returns `true` **only if** both `ai.global_enabled` (`parent_key`) AND `ai.tutor_chat` are `true`. Flipping `ai.global_enabled` to `false` instantaneously disables every child `ai.*` capability.
- **Write-through Redis Hash (`lms:governance:flags`):** Updates write to MySQL first, then sync the Redis hash and dispatch `FeatureFlagToggled` so Laravel, Node.js Gateway, and Python FastAPI read identical flag state in `< 1ms`.
- **Fail-closed for `ai.*` flags:** If both Redis and MySQL are unreachable while evaluating an `ai.*` flag, `FeatureFlagManager` fails **closed** (returns `false` → `503 AI_FEATURE_DISABLED`) so AI outages never crash or block core LMS transactions.

---

## Consequences

### Positive
- **Instant revocation & security:** Suspending a user or revoking a session invalidates Sanctum tokens immediately; `HttpOnly` cookies protect tokens from XSS.
- **Sub-millisecond authorization & kill-switch checks:** Redis-cached permissions and the `lms:governance:flags` hash avoid repeated RBAC/flag JOINs on every request.
- **Clean polyglot compatibility:** Node.js and FastAPI can read `lms:governance:flags` directly from Redis and verify RS256 JWTs offline without coupling to Laravel's database.
- **Graceful AI degradation:** Flipping one global switch isolates AI failures from the core platform.

### Trade-Offs & Risks
- **Cache invalidation discipline:** Role updates, permission seeds, and flag toggles must consistently update/invalidate Redis keys (`lms:identity:perms:{userId}` and `lms:governance:flags`).
- **RS256 key management:** Requires secure key generation, environment distribution, and a future rotation strategy (key IDs / `kid`).
- **CI Database Parity:** As we introduce `UUIDv7` primary keys, unique constraints, and transactional RBAC writes, CI must transition from SQLite `:memory:` to a real MySQL 8 service container (scheduled in Step 8 of Feature 1).
