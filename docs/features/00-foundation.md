# Feature 00 — Phase 0: Enterprise Foundation & Monorepo Architecture

> **Status:** Complete (pending final checkpoint sign-off)  
> **Related ADR:** [ADR-0001: Modular Monolith Core & Hybrid Local-First Workflow](../adr/0001-modular-monolith-and-hybrid-local-first.md)  
> **Frontend Spec:** [Frontend & Dashboard Architecture](../frontend/DASHBOARD_ARCHITECTURE.md)

---

## 1. Business Overview & Engineering Scenarios

Before writing business features for an Enterprise Distributed LMS with **5 engineers**, the repository must guarantee:
1. **Parallel Team Velocity:** Multiple engineers can build independent domains (Identity, Catalog, Video, Chat, AI) simultaneously without stepping on each other's files or breaking architectural boundaries.
2. **Low-Friction Local Onboarding (Windows):** A new engineer can clone the repo, start only lightweight infra (`docker compose --profile core up -d`), and run native Laravel + Next.js without melting their laptop's RAM.
3. **Production Observability from Day 1:** Every HTTP request gets a validated, time-ordered `X-Request-Id` correlation ID that flows automatically into logs and queued jobs, with a 12-factor JSON stderr log channel ready for Kubernetes + OpenSearch.
4. **Automated Quality & Security Gates:** Every PR is automatically checked for PHP style (Pint), static types (Larastan Level 6), module boundaries (Pest Arch), frontend linting/types (ESLint + `tsc`), and critical vulnerabilities/secrets (Trivy + Dependabot).

---

## 2. End-to-End Architecture & Sequence Diagrams

### 2.1 Monorepo & Hybrid Runtime Topology

```mermaid
flowchart TB
    subgraph Native["Native Host Execution (Windows Dev / K8s Pods in Prod)"]
        FE["Next.js 16 Frontend / BFF<br/>frontend/ (:3000)"]
        BE["Laravel 13 Modular Monolith<br/>backend/ (:8000)"]
        RT["Node.js Socket.io Gateway<br/>services/realtime-gateway (:4000)"]
        AI["Python FastAPI AI Service<br/>services/ai-service (:8001)"]
    end

    subgraph Docker["On-Demand Docker Profiles (docker-compose.yml)"]
        Core["Profile: core<br/>Redis (:6379) · Mailpit (:8025)"]
        Data["Profiles: db / search / graph / ai-vector<br/>MySQL · OpenSearch · Neo4j · Qdrant"]
        Async["Profiles: storage / messaging / streaming / serverless<br/>MinIO · RabbitMQ · Kafka (KRaft) · LocalStack"]
        Obs["Profile: observability<br/>Prometheus (:9090) · Grafana (:3001)"]
    end

    FE -->|REST + X-Request-Id| BE
    FE -->|WebSocket| RT
    FE -->|SSE| AI
    BE --> Core
    BE --> Data
    BE --> Async
    RT --> Core
    AI --> Data
    Obs -.->|scrapes /metrics| Native
```

### 2.2 Request Correlation ID & Structured Logging Flow

```mermaid
sequenceDiagram
    autonumber
    participant Client as Browser / Next.js BFF
    participant MW as AssignCorrelationId Middleware
    participant Ctx as Laravel Context
    participant App as Module Controller / Action
    participant Log as Monolog (single / json stderr)
    participant Queue as Queue Worker (Later Features)

    Client->>MW: HTTP Request (optional X-Request-Id)
    MW->>MW: Validate regex /^[A-Za-z0-9._:-]{8,128}$/
    alt Valid incoming ID
        MW->>Ctx: Context::add('correlation_id', incoming)
    else Missing or malicious ID
        MW->>Ctx: Context::add('correlation_id', Str::uuid7())
    end
    MW->>App: Forward request with normalized X-Request-Id header
    App->>Log: Log::info(...)
    Ctx-->>Log: Automatically attaches correlation_id metadata
    App-->>Queue: Dispatch Job (Context automatically serialized)
    App-->>MW: HTTP Response
    MW-->>Client: HTTP Response + X-Request-Id header
```

### 2.3 Path-Filtered GitHub Actions CI Pipeline

```mermaid
flowchart LR
    PR["Push / PR to master"] --> Filter["changes job<br/>(dorny/paths-filter)"]
    Filter -->|backend/** changed| BE["Backend Job<br/>Pint → Larastan L6 → Pest"]
    Filter -->|frontend/** changed| FE["Frontend Job<br/>npm ci → ESLint → next typegen & tsc"]
    PR --> Sec["Security Job (Always)<br/>Trivy FS Scan → SARIF Upload → Fail on CRITICAL"]
```

---

## 3. Code Walkthrough & Wiring Map

### 3.1 Root Repository & Tooling
| File | Responsibility |
| :--- | :--- |
| `.gitignore` | Excludes secrets (`.env`, `*.key`), dependencies (`vendor/`, `node_modules/`), builds (`.next/`), and IDE metadata (`.idea/`). |
| `.editorconfig` | Enforces UTF-8, `LF` line endings, and consistent indentation (4 spaces PHP, 2 spaces TS/JSON/YAML). |
| `README.md` | Onboarding guide, architecture diagram, ports table, Docker profile matrix, and Git conventions. |
| `docker-compose.yml` | 10 on-demand infrastructure profiles (`core`, `db`, `storage`, `messaging`, `streaming`, `search`, `graph`, `ai-vector`, `serverless`, `observability`) + `all`. |
| `infra/docker/prometheus.yml` | Prometheus scrape targets pointing to native host services via `host.docker.internal`. |

### 3.2 Laravel 13 Modular Monolith (`backend/`)
| File | Responsibility |
| :--- | :--- |
| `backend/composer.json` | Registers PSR-4 roots `Modules\` (`app/Modules/`) and `Shared\` (`app/Shared/`); defines `lint`, `lint:fix`, `analyse`, and `check` scripts. |
| `backend/app/Modules/Identity/Providers/IdentityServiceProvider.php` | Blueprint module provider registering `/api/v1/identity` routes and future contract bindings. |
| `backend/bootstrap/providers.php` | Boots `AppServiceProvider` and `IdentityServiceProvider`. |
| `backend/app/Shared/Http/Middleware/AssignCorrelationId.php` | Validates/generates UUIDv7 `X-Request-Id`, stores in Laravel `Context`, and echoes back in response headers. |
| `backend/bootstrap/app.php` | Prepends `AssignCorrelationId` globally so it runs before all other middleware; forces JSON exceptions on `api/*`. |
| `backend/config/logging.php` | Adds `json` channel (Monolog `StreamHandler` to `php://stderr` + `JsonFormatter` + `PsrLogMessageProcessor`). |
| `backend/pint.json` | Enforces Laravel style preset + `declare_strict_types`, alphabetical `ordered_imports`, `no_unused_imports`. |
| `backend/phpstan.neon` | Configures Larastan v3.15 / PHPStan at **Level 6** scanning `app/`. |
| `backend/phpunit.xml` | Registers `Unit`, `Feature`, and `Architecture` test suites. |
| `backend/tests/Architecture/ModularMonolithTest.php` | Pest 5 Arch rules: PHP/Security presets, strict types in `Modules`/`Shared`, `Shared` cannot use `Modules`, `Domain` cannot use `Presentation`/`Infrastructure`, no debug helpers. |
| `backend/tests/Feature/Shared/CorrelationIdTest.php` | 7 feature tests verifying UUIDv7 generation, valid header preservation, log-injection rejection, and `Context` exposure. |

### 3.3 Frontend, Decoupled Services & CI
| File | Responsibility |
| :--- | :--- |
| `docs/frontend/DASHBOARD_ARCHITECTURE.md` | Full Next.js 16 App Router guide, TailAdmin inventory, multi-role portal design, and BFF integration rules. |
| `frontend/eslint.config.mjs` | Excludes vendored `public/**` bundles; documents TailAdmin `set-state-in-effect` tech debt as warning. |
| `frontend/package.json` | Adds `"typecheck": "next typegen && tsc --noEmit"` so route types & `next-env.d.ts` exist before TypeScript checks. |
| `services/realtime-gateway/` | Node.js + TypeScript + Socket.io skeleton with `GET /health` on `:4000`. |
| `services/ai-service/` | Python + FastAPI skeleton with `GET /health` on `:8001`. |
| `.github/workflows/ci.yml` | Path-filtered Backend & Frontend CI jobs + Trivy SARIF security scan (fails on `CRITICAL`). |
| `.github/dependabot.yml` | Weekly/monthly automated dependency updates for Composer, npm, pip, GitHub Actions, and Docker Compose. |

---

## 4. Contracts & Quality Gates Summary

### HTTP Observability Contract (Applies to All Endpoints)
- **Request Header (Optional):** `X-Request-Id` — must match `/^[A-Za-z0-9._:-]{8,128}$/`; invalid values are silently discarded and replaced with a fresh UUIDv7.
- **Response Header (Always):** `X-Request-Id` — echoed on every HTTP response.
- **Log Format (Production/Containers):** Set `LOG_STACK=json` to emit structured JSON to `stderr` with `correlation_id` attached automatically via Laravel `Context`.

### Health Endpoints
| Service | Endpoint | Expected Response |
| :--- | :--- | :--- |
| Laravel Core | `GET http://localhost:8000/up` | HTTP `200` (Laravel built-in health check) |
| Real-time Gateway | `GET http://localhost:4000/health` | `{"status":"ok","service":"realtime-gateway"}` |
| AI Service | `GET http://localhost:8001/health` | `{"status":"ok","service":"ai-service"}` |

### Local Pre-PR Verification Commands
```powershell
# Backend (Pint + Larastan L6 + Pest Unit/Feature/Arch)
cd backend; composer check

# Frontend (ESLint + Next.js route typegen + TypeScript)
cd frontend; npm run lint; npm run typecheck

# Infrastructure syntax validation
docker compose --profile core config --quiet
```
