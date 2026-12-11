# Enterprise Distributed LMS — Master Roadmap

> **Rule:** Check off `[x]` each phase only after passing the Review & Checkpoint loop in `MENTOR_RULES.md`.

## Phase 0: Foundation
- [x] **Phase 0:** Monorepo structure (Laravel Core, Node.js Real-time Gateway, FastAPI AI Service, Next.js Frontend), Docker Compose with Profiles (to manage local RAM), Laravel Modular Monolith boundaries, coding standards (Larastan/Laravel Pint/ESLint), CI pipeline with Snyk/Dependabot, OpenTelemetry & structured logging.

## Core & Governance
- [ ] **Feature 1:** Identity, Granular RBAC, Security Basics & Feature Flags Engine (including the Global & Per-Feature AI Kill-Switch).
- [ ] **Feature 2:** Immutable Audit Logging Pipeline (Kafka -> OpenSearch).
- [ ] **Feature 3:** Course Catalog, Categories & OpenSearch Event-Driven Indexing.
- [ ] **Feature 4:** Course Authoring (sections/lessons, drafts/publishing, versioning).

## Media, Learning & Commerce
- [ ] **Feature 5:** Video Processing Pipeline (S3/MinIO pre-signed uploads, RabbitMQ workers, FFmpeg AES-128 HLS encryption, secure playback + live status pushes via Node.js Gateway).
- [ ] **Feature 6:** Enrollment & High-Concurrency Progress Tracking (Kafka heartbeats -> MySQL/Analytics).
- [ ] **Feature 7:** Payments & Monetization (Stripe, idempotent webhooks, refunds, ledger).
- [ ] **Feature 8:** Quizzes & Assignments.
- [ ] **Feature 9:** Notifications (Email/In-app via RabbitMQ & Node.js Real-time Gateway).
- [ ] **Feature 10:** Real-Time Student-Instructor Chat & Course Live Q&A (Node.js + TypeScript Socket.io Thin Gateway, Redis Pub/Sub adapter, JWT handshake auth, presence, typing indicators, read receipts, offline email fallback, per-course Instructor DM toggle, and AI Tutor deflection/escalation).
- [ ] **Feature 11:** Reviews & Ratings.
- [ ] **Feature 12:** Certificates (Event-driven Python AWS Lambda/LocalStack PDF generator).

## Graph & Production AI Engine (Decoupled & Toggleable)
- [ ] **Feature 13:** Skill Graph & Prerequisite Engine (Neo4j + Cypher queries + Graph recommendations).
- [ ] **Feature 14:** AI Foundation: FastAPI skeleton, LLM Gateway, Circuit Breaker & Kill-Switch enforcement, prompt versioning, token/cost tracking.
- [ ] **Feature 15:** Transcription + Embeddings + RAG Ingestion Pipeline (decoupled via Kafka/RabbitMQ).
- [ ] **Feature 16:** AI Tutor Chat (RAG with clickable video timestamp citations, SSE streaming, guardrails, Redis semantic caching).
- [ ] **Feature 17:** AI Quiz/Summary Generation + AI Authoring Assistant.
- [ ] **Feature 18:** LLM Evals & Monitoring (golden datasets, regression tests for prompts).

## Data Pipelines, Observability & Cloud-Native Scale
- [ ] **Feature 19:** Batch Analytics & Instructor Payouts (Apache Airflow DAGs + Analytics Dashboards).
- [ ] **Feature 20:** Observability, Performance & Load Testing (Prometheus, Grafana dashboards, k6 load testing, DB/Query tuning).
- [ ] **Feature 21:** Cloud-Native Production Deployment & Security Hardening (Kubernetes, Helm Charts, Terraform for AWS EKS/RDS/MSK/S3/IAM).

---

## Completed ADRs & Notes
- `0001-modular-monolith-and-hybrid-local-first.md` — Laravel 13 Modular Monolith (`Modules\` + `Shared\`), decoupled Node.js Gateway & FastAPI AI, Hybrid Local-First Docker Profiles, TailAdmin Next.js 16.
- `0002-identity-rbac-and-feature-flags.md` — Sanctum Core API Auth + RS256 Service JWTs, Custom Lean UUIDv7 RBAC inside `Modules\Identity`, Redis-backed Hierarchical AI Kill-Switch in `Modules\Governance`, Next.js HttpOnly Cookie BFF pattern.