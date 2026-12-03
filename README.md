# Enterprise Distributed Learning Management System

A production-grade, distributed LMS (in the spirit of Udemy / Coursera), built as a **Modular Monolith core** with decoupled real-time, AI, and data services.

> **Status:** 🚧 **Phase 0 — Foundation (in progress).** No business features are implemented yet. See [ROADMAP.md](docs/ROADMAP.md) for the full plan.

---

## Table of Contents

- [Architecture Overview](#architecture-overview)
- [Tech Stack](#tech-stack)
- [Repository Structure](#repository-structure)
- [Prerequisites](#prerequisites)
- [Getting Started](#getting-started)
- [Infrastructure Profiles (Docker)](#infrastructure-profiles-docker)
- [Quality Gates](#quality-gates)
- [Backend Module Boundaries](#backend-module-boundaries)
- [Git Workflow & Conventions](#git-workflow--conventions)
- [Documentation Index](#documentation-index)
- [Roadmap](#roadmap)

---

## Architecture Overview

```mermaid
flowchart LR
    User["Browser"] --> FE["Next.js Frontend / BFF<br/>(frontend/)"]

    FE -->|REST| Core["Laravel Core API<br/>Modular Monolith (backend/)"]
    FE -->|WebSocket| RT["Real-time Gateway<br/>Node.js + Socket.io<br/>(services/realtime-gateway)"]
    FE -->|SSE| AI["AI Service<br/>Python FastAPI<br/>(services/ai-service)"]

    Core --> MySQL[("MySQL 8")]
    Core --> Redis[("Redis")]
    Core --> RMQ["RabbitMQ"]
    Core --> Kafka["Kafka"]
    Core --> OS[("OpenSearch")]
    Core --> Neo[("Neo4j")]
    Core --> S3[("MinIO / S3")]

    RT --> Redis
    RT --> Kafka
    AI --> Qdrant[("Qdrant")]
    AI --> Redis
```

**Key principles**

- **Modular Monolith first:** Domain modules with strict boundaries inside Laravel, extractable later if needed.
- **Stateless app nodes:** Ready for horizontal scaling (Kubernetes HPA).
- **Decoupled & toggleable AI:** A Global + Per-Feature AI Kill-Switch and Circuit Breaker, so the LMS works 100% normally when AI is off or failing.
- **Hybrid local-first development:** App code runs natively on Windows; only infrastructure runs in Docker via on-demand profiles.

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Core Backend** | PHP 8.3+, **Laravel 13**, Pest 5, Larastan (PHPStan), Laravel Pint, Laravel Boost |
| **Frontend / BFF** | **Next.js 16** (App Router), React 19, TypeScript 5.9, Tailwind CSS v4, TailAdmin template, `next-intl` |
| **Real-time Gateway** | Node.js + TypeScript, Socket.io, Redis adapter |
| **AI Service** | Python 3.11+, FastAPI, Uvicorn |
| **Databases** | MySQL 8, Redis 7, Neo4j 5, Qdrant (vectors) |
| **Messaging & Streaming** | RabbitMQ, Apache Kafka (KRaft) |
| **Search & Storage** | OpenSearch, MinIO (S3-compatible) |
| **Observability** | Prometheus, Grafana, OpenTelemetry *(planned)*, Sentry *(planned)* |
| **Data Orchestration** | Apache Airflow *(planned)* |
| **Infra & Cloud** | Docker Compose (profiles), Kubernetes + Helm, Terraform (AWS) *(planned)* |
| **CI/CD & Security** | GitHub Actions, Dependabot, Trivy/Snyk *(planned — Phase 0 Step 5)* |

---

## Repository Structure

```text
.
├── backend/                     # Laravel 13 Core API (Modular Monolith)
│   ├── app/
│   │   ├── Modules/             # Domain modules (DDD-lite)
│   │   │   └── Identity/        # Blueprint module
│   │   │       ├── Contracts/       # Public API of the module (interfaces, DTOs)
│   │   │       ├── Domain/          # Models, Events, Enums (pure business rules)
│   │   │       ├── Application/     # Actions (use cases), DTOs
│   │   │       ├── Infrastructure/  # Persistence & external integrations
│   │   │       ├── Presentation/    # HTTP Controllers, Requests, Resources, Routes
│   │   │       └── Providers/       # Module ServiceProvider
│   │   └── Shared/              # Shared kernel (no business logic)
│   ├── tests/
│   │   ├── Architecture/        # Pest arch tests (module boundary guardrails)
│   │   ├── Feature/
│   │   └── Unit/
│   ├── phpstan.neon             # Larastan config (level 6)
│   └── pint.json                # Code style config (strict types)
│
├── frontend/                    # Next.js 16 + TailAdmin dashboard template
│   └── src/
│       ├── app/[locale]/        # App Router: (admin) & (full-width-pages) route groups
│       ├── components/ui/       # 38+ reusable UI primitives
│       ├── layout/              # Sidebar & header shell
│       ├── i18n/                # Locale routing (RTL-ready)
│       └── proxy.ts             # Request proxy (Next.js 16 middleware)
│
├── services/
│   ├── realtime-gateway/        # Node.js + TypeScript Socket.io gateway (skeleton)
│   └── ai-service/              # Python FastAPI AI engine (skeleton)
│
├── infra/
│   └── docker/                  # Infra configs (e.g. prometheus.yml)
│
├── docs/
│   ├── MENTOR_RULES.md          # Engineering & teaching rules for the project
│   ├── ROADMAP.md               # Master roadmap (Phase 0 + 21 features)
│   ├── adr/                     # Architecture Decision Records
│   ├── features/                # Per-feature reference docs (XX-feature-name.md)
│   └── frontend/
│       └── DASHBOARD_ARCHITECTURE.md
│
├── docker-compose.yml           # Infrastructure only, grouped by profiles
├── .editorconfig
└── .gitignore
```

---

## Prerequisites

| Tool | Version | Used by |
| :--- | :--- | :--- |
| PHP | 8.3+ | `backend/` |
| Composer | 2.x | `backend/` |
| MySQL | 8.x (native, or Docker `db` profile) | `backend/` |
| Node.js | 20+ | `frontend/`, `services/realtime-gateway/` |
| Python | 3.11+ | `services/ai-service/` |
| Docker Desktop | Latest | Infrastructure profiles |
| Git | Latest | — |

---

## Getting Started

### 1. Clone

```powershell
git clone https://github.com/MohamedFarouk9/Enterprise-Distributed-Learning-Management-System.git
cd Enterprise-Distributed-Learning-Management-System
```

### 2. Start core infrastructure

```powershell
docker compose --profile core up -d
```

### 3. Backend (Laravel)

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
# Configure DB_* in .env for your local MySQL, then:
php artisan migrate
php artisan serve          # http://localhost:8000
```

### 4. Frontend (Next.js)

```powershell
cd frontend
npm install
npm run dev                # http://localhost:3000
```

### 5. Real-time Gateway (optional for now)

```powershell
cd services/realtime-gateway
npm install
npm run dev                # http://localhost:4000/health
```

### 6. AI Service (optional for now)

```powershell
cd services/ai-service
python -m venv .venv
.venv\Scripts\Activate.ps1
pip install -e ".[dev]"
uvicorn app.main:app --reload --port 8001   # http://localhost:8001/health
```

### Local ports at a glance

| Service | URL |
| :--- | :--- |
| Laravel Core API | http://localhost:8000 |
| Next.js Frontend | http://localhost:3000 |
| Real-time Gateway | http://localhost:4000 |
| AI Service | http://localhost:8001 |
| Mailpit UI | http://localhost:8025 |
| RabbitMQ UI | http://localhost:15672 |
| MinIO Console | http://localhost:9001 |
| Neo4j Browser | http://localhost:7474 |
| Qdrant Dashboard | http://localhost:6333/dashboard |
| Prometheus | http://localhost:9090 |
| Grafana | http://localhost:3001 |

---

## Infrastructure Profiles (Docker)

Only infrastructure runs in Docker. Start just what your current feature needs to save RAM.

| Profile | Services | Needed from |
| :--- | :--- | :--- |
| `core` | Redis, Mailpit | Feature 1 |
| `db` | MySQL 8.4 *(optional, if no native MySQL)* | Any |
| `storage` | MinIO | Feature 5 |
| `messaging` | RabbitMQ | Features 5, 9 |
| `streaming` | Kafka (KRaft) | Features 2, 6, 15 |
| `search` | OpenSearch | Features 2, 3 |
| `graph` | Neo4j | Feature 13 |
| `ai-vector` | Qdrant | Features 15, 16 |
| `serverless` | LocalStack | Feature 12 |
| `observability` | Prometheus, Grafana | Feature 20 |
| `all` | core + storage + messaging + streaming + search | — |

```powershell
docker compose --profile core --profile messaging up -d   # start
docker compose --profile core --profile messaging down    # stop
```

> Default dev credentials live in [docker-compose.yml](docker-compose.yml) and can be overridden via a root `.env`. **Never use them outside local development.**

---

## Quality Gates

Run before every pull request:

```powershell
# Backend
cd backend
composer check        # Pint (style) + Larastan level 6 + Pest (Unit, Feature, Architecture)
composer lint:fix     # Auto-fix code style

# Frontend
cd frontend
npm run lint
npx tsc --noEmit
```

---

## Backend Module Boundaries

Enforced automatically by [ModularMonolithTest.php](backend/tests/Architecture/ModularMonolithTest.php):

1. A module may talk to another module **only** through its `Contracts/` or via **domain events** — never by importing another module's models or internals.
2. `Shared\` must **never** depend on `Modules\`.
3. `Domain/` must **never** depend on `Presentation/` or `Infrastructure/`.
4. All `Modules\` and `Shared\` code uses `declare(strict_types=1);`.
5. No debug calls (`dd`, `dump`, `ray`, `var_dump`, `print_r`) in committed code.

Namespaces (see [composer.json](backend/composer.json)):

| Namespace | Path |
| :--- | :--- |
| `App\` | `backend/app/` |
| `Modules\` | `backend/app/Modules/` |
| `Shared\` | `backend/app/Shared/` |

---

## Git Workflow & Conventions

- **Trunk-based development:** short-lived branches merged into `master` via PR.
- **Conventional Commits:**
  - `feat(identity): add RBAC permission seeder`
  - `fix(enrollment): prevent duplicate enrollment race condition`
  - `chore(quality): ...`, `docs: ...`, `test: ...`, `refactor: ...`
- Every architectural decision is recorded as an ADR in [`docs/adr/`](docs/adr/).
- Every completed feature ships with its reference doc in [`docs/features/`](docs/features/).

---

## Documentation Index

| Document | Purpose |
| :--- | :--- |
| [docs/ROADMAP.md](docs/ROADMAP.md) | Master roadmap & progress tracking |
| [docs/MENTOR_RULES.md](docs/MENTOR_RULES.md) | Engineering rules, quality bar & feature delivery loop |
| [docs/frontend/DASHBOARD_ARCHITECTURE.md](docs/frontend/DASHBOARD_ARCHITECTURE.md) | Frontend structure, Next.js concepts & portal architecture |
| [docs/adr/](docs/adr/) | Architecture Decision Records |
| [docs/features/](docs/features/) | Per-feature reference docs |

---

## Roadmap

| Area | Features |
| :--- | :--- |
| **Foundation** | Phase 0 — Monorepo, module boundaries, quality gates, Docker profiles, CI, logging |
| **Core & Governance** | 1. Identity, RBAC & AI Kill-Switch · 2. Audit Logging · 3. Catalog & Search · 4. Course Authoring |
| **Media, Learning & Commerce** | 5. Video Pipeline · 6. Enrollment & Progress · 7. Payments · 8. Quizzes · 9. Notifications · 10. Real-time Chat & Q&A · 11. Reviews · 12. Certificates |
| **Graph & AI Engine** | 13. Skill Graph · 14. AI Foundation · 15. RAG Ingestion · 16. AI Tutor · 17. AI Authoring · 18. LLM Evals |
| **Data & Cloud-Native** | 19. Airflow Analytics & Payouts · 20. Observability & Load Testing · 21. Kubernetes, Helm & Terraform |

Full details and checkboxes: [docs/ROADMAP.md](docs/ROADMAP.md).
