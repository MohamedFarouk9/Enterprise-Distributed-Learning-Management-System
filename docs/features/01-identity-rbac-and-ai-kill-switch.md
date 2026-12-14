# Feature 01 — Identity, Granular RBAC & Hierarchical AI Kill-Switch

> **Status:** Complete  
> **Related ADR:** [ADR-0002: Identity, Granular RBAC, Hybrid Auth & Hierarchical AI Kill-Switch](../adr/0002-identity-rbac-and-feature-flags.md)  
> **Frontend Guides:** [01-identity-auth-and-admin-users.md](../frontend/01-identity-auth-and-admin-users.md) · [NEXTJS_COMPLETE_GUIDE.md](../frontend/NEXTJS_COMPLETE_GUIDE.md)  
> **Q&A Reference:** [01-identity-rbac-and-ai-kill-switch.md](../qa/01-identity-rbac-and-ai-kill-switch.md)

---

## 1. Business Overview & User Scenarios

Feature 1 builds the security, authorization, and AI safety foundation required by every downstream LMS domain:

1. **Student Self-Registration & Login:** New learners register (`POST /auth/register`), receive the default `student` role inside an ACID transaction, and authenticate via Sanctum Bearer tokens stored server-side inside `HttpOnly` cookies by the Next.js BFF.
2. **Granular RBAC (`Student`, `Instructor`, `Admin`):** Routes authorize against typed `domain.resource.action` permissions (`can:identity.users.view`, `can:governance.flags.toggle`) rather than hardcoded role names, backed by an Octane-safe Redis/cache permission resolver (`Gate::before`).
3. **Instant Account Suspension & Token Revocation:** Suspending a user immediately deletes all their Sanctum tokens and blocks any in-flight token via `EnsureUserIsActive` (`403 ACCOUNT_SUSPENDED`).
4. **Last-Admin Lockout Protection:** Concurrent-safe DB locking (`lockForUpdate()`) forbids admins from suspending themselves, removing their own `admin` role, or demoting/suspending the last remaining active administrator.
5. **Global & Per-Feature AI Kill-Switch:** Admins can toggle individual AI capabilities (`ai.tutor_chat`, `ai.quiz_generation`, `ai.auto_transcription`, `ai.authoring_assistant`, `ai.semantic_recommendations`) or flip the master `ai.global_enabled` switch from `/admin/feature-flags`, returning `503 AI_FEATURE_DISABLED` in `< 1ms` while keeping 100% of core LMS features operational.
6. **High-Volume Load Seeding:** `BigDataSeeder` seeds 10,000 realistic `UUIDv7` users + role assignments in ~1 second for real MySQL pagination/filtering verification.

---

## 2. End-to-End Architecture & Sequence Diagrams

### 2.1 Auth + Next.js `HttpOnly` BFF + Catch-All Proxy Flow

```mermaid
sequenceDiagram
    autonumber
    participant Browser as Browser (Next.js Client + TanStack Query)
    participant Proxy as src/proxy.ts (Route Guard)
    participant BFF as Next.js BFF (/api/auth/* & /api/v1/[...path])
    participant Auth as Laravel Modules\Identity (Sanctum + RBAC)
    participant DB as MySQL 8 (UUIDv7)

    Browser->>BFF: POST /api/auth/login (email, password)
    BFF->>Auth: POST /api/v1/identity/auth/login
    Auth->>DB: Select user + verify Hash::check() BEFORE status check
    alt Invalid credentials
        Auth-->>BFF: 401 INVALID_CREDENTIALS (identical for unknown/wrong pass)
    else Suspended account
        Auth-->>BFF: 403 ACCOUNT_SUSPENDED
    else Active user
        Auth->>DB: Insert Sanctum token (lms_ prefix, uuidMorphs)
        Auth-->>BFF: 200 { token, user: { roles, permissions } }
        BFF-->>Browser: 200 { user } + Set-Cookie: lms_access_token (HttpOnly)
    end

    Browser->>Proxy: GET /admin/users (cookie attached automatically)
    Proxy->>BFF: Forward /api/v1/identity/users?page=1 via Catch-All Proxy
    BFF->>Auth: GET /api/v1/identity/users + Authorization: Bearer <token>
    Auth-->>Browser: 200 Paginated Users
```

### 2.2 RBAC Cached Gate & Hierarchical AI Kill-Switch Flow

```mermaid
flowchart LR
    Req["Incoming API Request"] --> Auth["auth:sanctum + active middleware"]
    Auth -->|"Suspended?"| Block403["Delete all tokens -> 403 ACCOUNT_SUSPENDED"]
    Auth -->|"Active"| Gate["Gate::before -> CachedPermissionResolver"]
    Gate -->|"O(1) versioned cache hit (0 SQL)"| CanCheck{"Has Permission?"}
    CanCheck -->|"No"| Deny403["403 Forbidden"]
    CanCheck -->|"Yes"| FlagMW["EnsureFeatureEnabled (feature:ai.*)"]
    FlagMW -->|"Read cached flags + walk parent_key"| FlagCheck{"ai.global_enabled AND child?"}
    FlagCheck -->|"False or storage failure"| Fail503["503 AI_FEATURE_DISABLED"]
    FlagCheck -->|"True"| Controller["Execute Controller Action"]
```

---

## 3. Code Walkthrough & Wiring Map

### 3.1 `Modules\Identity` (`backend/app/Modules/Identity/`)
| Layer | Files | Responsibility |
| :--- | :--- | :--- |
| **Contracts** | `Contracts/PermissionResolver.php` | Public interface for resolving and invalidating user permission slugs. |
| **Domain** | `Domain/Models/{User,Role,Permission}.php`, `Domain/Enums/{UserStatus,RoleSlug,PermissionSlug}.php`, `Domain/Events/{UserRolesSynced,UserStatusChanged}.php`, `Domain/Exceptions/{InvalidCredentialsException,AccountSuspendedException,AdminSafetyViolationException}.php` | Pure domain models (`UUIDv7`), typed role/permission enums, post-commit events, and admin safety invariants. |
| **Application** | `Application/DTOs/{RegisterUserData,LoginCredentials,AuthResult}.php`, `Application/Actions/{RegisterUser,LoginUser,LogoutUser,GetAuthenticatedProfile,ListRoles,ListUsers,SyncUserRoles,UpdateUserStatus}.php` | Transaction-safe use cases, enumeration-safe login, `lockForUpdate()` last-admin guard, wildcard-escaped `LIKE ? ESCAPE '!'` search. |
| **Infrastructure** | `Infrastructure/Auth/CachedPermissionResolver.php` | Single-join SQL resolution, request-scoped `$memo` (`scoped()`), O(1) version-bumped global invalidation. |
| **Presentation** | `Presentation/Http/Middleware/EnsureUserIsActive.php`, `Requests/{Register,Login,ListUsers,SyncUserRoles,UpdateUserStatus}Request.php`, `Resources/{AuthenticatedUser,AdminUser,Role}Resource.php`, `Controllers/{Auth,RoleManagement,UserManagement}Controller.php`, `Presentation/Routes/api.php` | HTTP API endpoints, rate limiting (`identity-login`, `identity-register`), UUID route constraints, and RBAC route middleware. |
| **Provider** | `Providers/IdentityServiceProvider.php` | Scopes `PermissionResolver`, wires `Gate::before`, registers `active` middleware and rate limiters. |

### 3.2 `Modules\Governance` & Shared (`backend/app/Modules/Governance/` & `Shared/`)
| Layer | Files | Responsibility |
| :--- | :--- | :--- |
| **Contracts** | `Contracts/{FeatureFlagManager,FeatureFlagState}.php` | Public contract and immutable DTO for flag evaluation & toggling (no dependency on `Modules\Identity`). |
| **Domain** | `Domain/Models/FeatureFlag.php`, `Domain/Enums/FeatureFlagKey.php`, `Domain/Events/FeatureFlagToggled.php`, `Domain/Exceptions/FeatureFlagNotFoundException.php` | Canonical 6 AI flags (`ai.global_enabled` + 5 child flags) and toggle domain event. |
| **Infrastructure** | `Infrastructure/Cache/CachedFeatureFlagManager.php` | Hierarchical parent-chain evaluation, `lockForUpdate()` toggling, fail-closed `ai.*` fallback. |
| **Presentation** | `Presentation/Http/Middleware/EnsureFeatureEnabled.php`, `Requests/ToggleFeatureFlagRequest.php`, `Controllers/FeatureFlagController.php`, `Presentation/Routes/api.php` | `feature:` route middleware (`503 AI_FEATURE_DISABLED`) and Governance flags REST API. |
| **Provider & Shared** | `Providers/GovernanceServiceProvider.php`, `Shared/Http/Middleware/SecurityHeaders.php`, `config/{sanctum,cors}.php` | Scopes `FeatureFlagManager`, registers `feature` alias, global security headers, strict CORS, `lms_` token prefix. |

### 3.3 Migrations, Seeders, Tests & CI
- **Migrations:** `0001_01_01_000000_create_users_table.php` (`uuid` PK + `status`), `2026_12_11_161414_create_personal_access_tokens_table.php` (`uuidMorphs`), `2026_12_11_170000_create_rbac_tables.php`, `2026_12_13_200000_create_feature_flags_table.php`.
- **Seeders:** `RbacSeeder.php`, `FeatureFlagSeeder.php`, `DatabaseSeeder.php` (3 demo accounts), `BigDataSeeder.php` (10,000 chunked load-test users in ~1s).
- **Tests (50 passed, 316 assertions):** `UserModelTest.php`, `RbacGateTest.php`, `AuthEndpointsTest.php`, `AdminUserManagementTest.php`, `FeatureFlagsTest.php`, `SecurityHeadersTest.php`, `ModularMonolithTest.php`.
- **CI:** `.github/workflows/ci.yml` runs backend Pint + Larastan Level 6 + Pest against a real **MySQL 8.4** service container.

### 3.4 Frontend (`frontend/` — Next.js 16 + TanStack Query v5 + TailAdmin)
- **BFF & Proxy:** `src/proxy.ts`, `src/app/api/auth/{login,register,logout,clear}/route.ts`, `src/app/api/v1/[...path]/route.ts` (Catch-All BFF proxy).
- **Core & Providers:** `src/providers/query-provider.tsx`, `src/lib/api/client.ts`, `src/lib/auth/{constants,types,server}.ts`, `src/context/auth-context.tsx`, `src/layout/app-layout/dashboard-shell.tsx`.
- **TailAdmin Shell & Pages:** `sign-in/form.tsx`, `sign-up/{form,schema}.ts`, `user-dropdown/index.tsx`, `sidebar/{data,index,types}.tsx`, `admin/users/page.tsx` (`features/identity/*`), `admin/feature-flags/page.tsx` (`features/governance/*`).

---

## 4. Database Schema & API Contracts Summary

### Database Tables
| Table | Key Columns & Constraints |
| :--- | :--- |
| `users` | `id` (UUIDv7 PK), `name`, `email` (unique), `password`, `status` (`active` \| `suspended`, indexed) |
| `personal_access_tokens` | `id`, `tokenable_type` + `tokenable_id` (`uuidMorphs`), `token` (unique SHA-256), `expires_at` (7 days) |
| `roles` / `permissions` | `id` (UUID PK), `slug` (unique), `name`, `module` (indexed on `permissions`) |
| `role_permission` / `user_role` | Composite PKs with `cascadeOnDelete()`; `user_role.role_id` indexed |
| `feature_flags` | `id` (UUID PK), `key` (unique), `is_enabled` (bool), `parent_key` (indexed), `updated_by` (nullable UUID, no cross-module FK) |

### REST API Endpoints (`/api/v1`)
| Method & Path | Protection / Rate Limit | Notes |
| :--- | :--- | :--- |
| `POST /identity/auth/register` | Public (`throttle:identity-register`, 5/min/IP) | Assigns `student` role + returns `201` with `lms_` token |
| `POST /identity/auth/login` | Public (`throttle:identity-login`, 5/min/`email\|IP`) | Enumeration-safe `401` / `403 ACCOUNT_SUSPENDED` |
| `POST /identity/auth/logout` | `auth:sanctum`, `active` | Revokes current token (`204`) |
| `GET /identity/auth/me` | `auth:sanctum`, `active` | Returns user, roles & resolved permissions |
| `GET /identity/roles` | `auth:sanctum`, `active`, `can:identity.roles.view` | Lists roles with eager-loaded permissions |
| `GET /identity/users` | `auth:sanctum`, `active`, `can:identity.users.view` | Paginated directory with `status`, `role`, `search` filters |
| `PUT /identity/users/{user}/roles` | `auth:sanctum`, `active`, `can:identity.roles.assign` | UUID route constraint, `lockForUpdate()`, Last-Admin guard |
| `PATCH /identity/users/{user}/status` | `auth:sanctum`, `active`, `can:identity.users.suspend` | Instant token deletion on `suspended`, Last-Admin guard |
| `GET /governance/flags` | `auth:sanctum`, `active` | Returns all flags + computed `effective_map` |
| `PATCH /governance/flags/{key}` | `auth:sanctum`, `active`, `can:governance.flags.toggle` | Updates flag, refreshes cache, emits `FeatureFlagToggled` |
