# Project Q&A Roadmap — Enterprise Distributed LMS

> **How this works:**
> At the end of each feature, deep comprehension questions (including *"what breaks at 100x scale?"* and useful bonus questions) plus 2 Senior/Staff interview Q&As are written in **pure English** inside a dedicated per-feature file under `docs/qa/` (mirroring `docs/features/`).
> Each entry follows one focused structure: **Explanation & Analogy** → **Diagram / Code** → **Model Answer (Interview-Ready)** → **Key Takeaway** → **Gaps in My Answer**.

---

## Master Index & Progress Tracker

| Feature | Checkpoint Qs | Status | Q&A File |
| :--- | :--- | :--- | :--- |
| **Phase 0:** Foundation & Monorepo Architecture | 6 | ✅ Reviewed | [00-foundation.md](qa/00-foundation.md) |
| **Feature 1:** Identity, Granular RBAC & AI Kill-Switch | 3 | ⏳ Awaiting answers | [01-identity-rbac-and-ai-kill-switch.md](qa/01-identity-rbac-and-ai-kill-switch.md) |
| **Feature 2:** Immutable Audit Logging Pipeline (Kafka -> OpenSearch) | — | Not started | _Pending_ |
| **Feature 3:** Course Catalog, Categories & OpenSearch Indexing | — | Not started | _Pending_ |
| **Feature 4:** Course Authoring (Sections/Lessons, Drafts, Versioning) | — | Not started | _Pending_ |
| **Feature 5:** Video Processing Pipeline (S3/MinIO, RabbitMQ, HLS) | — | Not started | _Pending_ |
| **Feature 6:** Enrollment & High-Concurrency Progress Tracking | — | Not started | _Pending_ |
| **Feature 7:** Payments & Monetization (Stripe, Webhooks, Ledger) | — | Not started | _Pending_ |
| **Feature 8:** Quizzes & Assignments | — | Not started | _Pending_ |
| **Feature 9:** Notifications (Email/In-app via RabbitMQ & Gateway) | — | Not started | _Pending_ |
| **Feature 10:** Real-Time Student-Instructor Chat & Course Live Q&A | — | Not started | _Pending_ |
| **Feature 11:** Reviews & Ratings | — | Not started | _Pending_ |
| **Feature 12:** Certificates (Python AWS Lambda / LocalStack PDF) | — | Not started | _Pending_ |
| **Feature 13:** Skill Graph & Prerequisite Engine (Neo4j + Cypher) | — | Not started | _Pending_ |
| **Feature 14:** AI Foundation (LLM Gateway, Circuit Breaker, Kill-Switch) | — | Not started | _Pending_ |
| **Feature 15:** Transcription + Embeddings + RAG Ingestion Pipeline | — | Not started | _Pending_ |
| **Feature 16:** AI Tutor Chat (RAG Citations, SSE, Semantic Cache) | — | Not started | _Pending_ |
| **Feature 17:** AI Quiz/Summary Generation + AI Authoring Assistant | — | Not started | _Pending_ |
| **Feature 18:** LLM Evals & Monitoring (Golden Datasets, Regression) | — | Not started | _Pending_ |
| **Feature 19:** Batch Analytics & Instructor Payouts (Apache Airflow) | — | Not started | _Pending_ |
| **Feature 20:** Observability, Performance & Load Testing (Prometheus/Grafana/k6) | — | Not started | _Pending_ |
| **Feature 21:** Cloud-Native Deployment & Hardening (K8s, Helm, Terraform) | — | Not started | _Pending_ |
