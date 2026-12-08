# ADR-0001: Modular Monolith Core with Decoupled Services & Hybrid Local-First Workflow

- **Status:** Accepted
- **Date:** 2026-12-08
- **Deciders:** Principal Architect & Engineering Team (5 Engineers)
- **Scope:** Phase 0 — Foundation (`backend/`, `frontend/`, `services/`, `docker-compose.yml`)

---

## Context

We are building an Enterprise Distributed Learning Management System (Udemy/Coursera scale) with a team of **5 engineers** developing primarily on **Windows** machines. The platform must support:
- High-concurrency transactional LMS workflows (RBAC, catalog, authoring, enrollments, payments, quizzes).
- High-connection-count real-time features (live course Q&A, student-instructor chat, video transcoding status pushes).
- Compute-heavy, third-party-dependent AI workflows (RAG AI Tutor, transcription, summaries) that must be **100% toggleable** via a Global & Per-Feature Kill-Switch.
- Independent parallel development across 5 engineers without merge-conflict bottlenecks or local machine RAM exhaustion.

---

## Decisions

### 1. Laravel 13 Modular Monolith (DDD-lite) as the Core Domain Engine
Instead of splitting the core business domain into 10+ microservices on Day 1, all transactional LMS domains live inside `backend/app/Modules/<Domain>/` with a strict 6-folder blueprint:
- `Contracts/` — The **only** public surface other modules may import (Interfaces & DTOs).
- `Domain/` — Models, Enums, Events, Value Objects (pure business logic).
- `Application/` — Use-case Actions, DTOs, Jobs, Listeners.
- `Infrastructure/` — Persistence & external adapters.
- `Presentation/` — HTTP Controllers, Form Requests, API Resources, Routes.
- `Providers/` — Module ServiceProvider binding Contracts to Implementations.

Cross-cutting primitives (no business logic) live in `backend/app/Shared/`. Boundaries are enforced automatically via **Pest 5 Architecture Tests** (`tests/Architecture/ModularMonolithTest.php`) and **Larastan Level 6**.

### 2. Polyglot Decoupled Services ONLY Where Runtime Characteristics Demand It
We extract only two services outside Laravel from the start:
- **`services/realtime-gateway` (Node.js + TypeScript + Socket.io):** Event-driven, long-lived WebSocket connections where PHP's request-per-process model is suboptimal; decoupled from Laravel via Redis Pub/Sub & Kafka.
- **`services/ai-service` (Python + FastAPI):** Native ecosystem for LLMs, embeddings, RAG, and evaluation pipelines; isolated behind a Circuit Breaker & Kill-Switch so LLM outages never degrade core LMS traffic.

### 3. Hybrid Local-First Development with Docker Compose Profiles
- **Application code runs natively on Windows** (PHP 8.5, Node.js, Python) to avoid Docker Desktop bind-mount latency and file-watcher bugs.
- **External infrastructure runs in Docker via on-demand Profiles** (`core`, `db`, `storage`, `messaging`, `streaming`, `search`, `graph`, `ai-vector`, `serverless`, `observability`). Each engineer starts only the profile required for their current feature, keeping RAM usage minimal.

### 4. Pre-Built TailAdmin Next.js 16 Template (`frontend/`)
We adopt TailAdmin Free Next.js (App Router + React 19 + Tailwind CSS v4 + `next-intl` with RTL support) and map Student, Instructor, and Admin portals onto its layout shell rather than building a design system from scratch.

---

## Consequences

### Positive
- **Zero distributed-transaction tax** across core LMS domains (single ACID MySQL database while preserving clean extraction seams).
- **Parallel 5-engineer velocity:** Engineers own separate `Modules/*` directories with automated CI boundary checks.
- **Fast local feedback loop:** Native execution + lightweight `core` profile (Redis + Mailpit only) boots in seconds.
- **Future extraction path:** Any hot module (e.g., Video Pipeline or Payments) can be extracted into a standalone microservice later because callers only depend on `Contracts/` and Domain Events.

### Trade-Offs & Risks
- **Discipline required on module boundaries:** Because everything shares one PHP process, nothing stops an engineer from importing another module's Eloquent Model unless Pest Architecture Tests enforce cross-module rules as new modules are added.
- **SQLite vs. MySQL drift in CI:** Current Phase 0 CI uses SQLite `:memory:` for speed; once MySQL-specific features (locking, JSON indexes, partitioning) are introduced, CI must run against a real MySQL 8 service container.
- **Polyglot CI/dependency maintenance:** Four runtimes (PHP, Next.js, Node.js, Python) require centralized dependency scanning (Dependabot + Trivy) and consistent `X-Request-Id` correlation propagation.
