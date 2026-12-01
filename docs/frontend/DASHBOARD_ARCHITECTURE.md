# Enterprise LMS — Frontend & Dashboard Architecture (`frontend/`)

> **Template Base:** TailAdmin Free Next.js (`v2.5.2`) — **Next.js 16.4.6 (App Router)** + **React 19.3.1** + **TypeScript 5.9** + **Tailwind CSS v4** + **`next-intl` (i18n & RTL ready)**.
>
> **Golden Rule:** Never scaffold from scratch (`create-next-app`) and never write custom CSS from scratch. Reuse the existing TailAdmin layouts, Tailwind v4 tokens, and `src/components/ui/*` primitives.

---

## 1. Next.js App Router — First Principles (Quick Guide for Backend Engineers)

If you come from Laravel / REST APIs, think of Next.js App Router with these exact equivalents:

| Next.js Concept | Laravel Mental Model | Where It Lives in Our Template |
| :--- | :--- | :--- |
| **File-based Routing (`page.tsx`)** | `routes/web.php` + Controller action | Every folder with a `page.tsx` becomes a URL route (e.g., `signin/page.tsx` → `/signin`). |
| **Route Groups `(folder)`** | `Route::middleware(...)->group(...)` | Folders wrapped in `()` like `(admin)` or `(full-width-pages)` organize routes and share a `layout.tsx` **without appearing in the URL**. |
| **Dynamic Segment `[locale]`** | Route parameter `{locale}` | `src/app/[locale]/` captures the language (`en`, and later `ar` with RTL). Currently `localePrefix: "never"` in `src/i18n/routing.ts`, so URLs stay clean (`/signin`, not `/en/signin`). |
| **`layout.tsx`** | Blade `@extends('layouts.app')` + `@yield('content')` | Wraps all nested `page.tsx` files and **persists across navigations** (Sidebar doesn't re-mount when switching pages!). |
| **Server Component (Default)** | Blade template rendered on PHP server | Runs **only on the Node.js server**. Can `async/await` API calls directly, ships **0 KB** of JS to the browser, cannot use `useState`/`onClick`. |
| **Client Component (`"use client"`)** | Interactive Vue/React island in browser | Runs in the browser. Required for `useState`, `useEffect`, `onClick`, forms, charts, WebSockets (`Socket.io`), and browser APIs. |
| **`src/proxy.ts`** *(Next.js 16)* | Laravel Global HTTP Middleware | Formerly `middleware.ts` in Next.js 14/15. Intercepts every request **before** rendering (currently runs `next-intl` routing; we will chain RBAC/Auth route guards here in Feature 1). |

---

## 2. Current Template Inventory (`frontend/src/`)

```text
frontend/src/
├── proxy.ts                              # Next.js 16 request proxy (currently next-intl middleware)
├── i18n/                                 # Locale routing (en default, RTL helper ready for ar)
├── context/
│   └── theme-context.tsx                 # Light / Dark mode state
├── layout/
│   ├── app-layout/
│   │   ├── header/                       # Top navbar (search, notifications, user menu, theme toggle)
│   │   └── sidebar/                      # Collapsible sidebar driven by `data.tsx`
│   └── header/                           # Notification dropdown, theme toggler, user dropdown
├── components/
│   ├── ui/                               # 38+ reusable primitives (button, table, dialog, tabs, switch,
│   │                                     # progress-bar, video, input-otp, file-input, badge, card, etc.)
│   ├── common/                           # Shared helpers
│   ├── main/                             # Demo pages (dashboard, tables, forms, calendar, profile)
│   └── others/                           # Demo auth forms, ApexCharts wrappers, UI showcases
└── app/
    ├── globals.css                       # Tailwind v4 theme & design tokens
    └── [locale]/
        ├── layout.tsx                    # RootLayout (Server Component): HTML, Outfit font, RTL, Providers
        ├── (admin)/
        │   ├── layout.tsx                # AdminLayout (Client Component): SidebarProvider + AppSidebar + AppHeader
        │   └── page.tsx                  # Dashboard home (`/`)
        └── (full-width-pages)/
            ├── layout.tsx                # Full-width wrapper (no sidebar)
            ├── (auth)/signin/page.tsx    # `/signin`
            ├── (auth)/signup/page.tsx    # `/signup`
            └── (error-pages)/error-404/  # `/error-404`
```

### Key Pre-Installed Libraries (Already in `package.json` — Do Not Duplicate)
- **Forms & Validation:** `react-hook-form` + `@hookform/resolvers` + `zod`
- **Data Tables:** `@tanstack/react-table`
- **Charts & Analytics:** `apexcharts` + `react-apexcharts`
- **File Uploads (Video/Docs):** `react-dropzone`
- **UI Primitives & Styling:** `@base-ui/react`, `class-variance-authority`, `clsx`, `tailwind-merge`
- **OTP / 2FA & Dates:** `input-otp`, `date-fns`, `@fullcalendar/react`

---

## 3. Target Enterprise LMS Portal Architecture

We will keep the TailAdmin shell intact and map our **3 roles (Student, Instructor, Admin)** + **Public Catalog** onto clean Route Groups:

```mermaid
flowchart TD
    Req["Incoming Request"] --> Proxy["src/proxy.ts (i18n + Auth/RBAC Guard)"]
    Proxy --> Root["[locale]/layout.tsx (RootLayout: Theme + Intl + RTL)"]

    Root --> Public["(public)/ — Server Components (SEO)"]
    Public --> P1["/courses — Catalog & OpenSearch"]
    Public --> P2["/courses/[slug] — Course Landing & Reviews"]

    Root --> Auth["(full-width-pages)/(auth)/ — No Sidebar"]
    Auth --> A1["/signin, /signup, /forgot-password"]

    Root --> Shell["(admin)/ — TailAdmin Shell (AppSidebar + AppHeader)"]
    Shell --> Student["/student/* — My Courses, Video Player + AI Tutor, Quizzes, Chat, Certificates"]
    Shell --> Instructor["/instructor/* — Course Builder, Video Uploads, Q&A/DMs, Analytics, Payouts"]
    Shell --> Admin["/admin/* — Users & RBAC, AI Kill-Switch Toggles, Audit Logs, Platform Metrics"]
```

### Role-Aware Navigation (`src/layout/app-layout/sidebar/data.tsx`)
Instead of building 3 separate sidebars, we will evolve `sidebar/data.tsx` into a **permission-filtered navigation config**:
- **Student menu:** Browse Courses, My Learning, Messages & Q&A, Certificates, Profile.
- **Instructor menu:** Instructor Dashboard, My Courses (Authoring), Video Pipeline Status, Student Q&A & DMs, Revenue & Payouts.
- **Admin menu:** System Overview, Users & Roles (RBAC), **AI Governance & Kill-Switch**, Audit Logs, Categories, Platform Analytics.

---

## 4. BFF & Multi-Backend Communication Architecture

```mermaid
flowchart LR
    Browser["Next.js Client Components"] -->|REST / HttpOnly Cookie| BFF["Next.js Server Components & Route Handlers (/api/*)"]
    BFF -->|Internal HTTP| Laravel["Laravel 13 Core API (/api/v1/*)"]
    Browser -->|WebSocket + JWT| Realtime["Node.js Socket.io Gateway (Chat, Live Q&A, Video Status)"]
    Browser -->|SSE Stream + JWT| AI["Python FastAPI AI Service (AI Tutor RAG)"]
```

### Strict Integration Rules
1. **API Client Layer (`src/lib/api/`):** Centralize all fetch wrappers (typed with Zod/TypeScript) — never scatter raw `fetch('http://localhost:8000/...')` inside UI components.
2. **Feature-First Organization (`src/features/`):** Keep domain UI & hooks grouped by feature (e.g., `src/features/auth/`, `src/features/courses/`, `src/features/ai-tutor/`) and keep `src/app/` thin (only routing, layouts, and data loading).
3. **Server Components by Default:** Fetch read-only data (catalog, course details, analytics initial state) in Server Components; push `"use client"` down to interactive leaf components (forms, filters, video player, chat box, AI Kill-Switch toggle).
4. **Environment Variables:**
   - Server-only secrets/internal URLs: `BACKEND_INTERNAL_URL` (no `NEXT_PUBLIC_` prefix).
   - Browser-safe URLs only: `NEXT_PUBLIC_API_URL`, `NEXT_PUBLIC_REALTIME_URL`, `NEXT_PUBLIC_AI_URL`.
5. **Graceful AI Degradation:** Every AI UI widget (AI Tutor drawer, AI Quiz generator, AI Summary button) must read the Feature Flag state from Laravel and **hide/disable cleanly** when the Admin flips the Global or Per-Feature AI Kill-Switch.

---

## 5. Team Workflow Rules (5 Engineers)
- **Before creating any new component:** Check `src/components/ui/` first (38 primitives already exist).
- **Before pushing any frontend PR:** Run `npm run lint` and `npx tsc --noEmit` inside `frontend/`.
- **Keep TailAdmin demo pages** until Feature 1–3 replace them, so engineers can visually reference existing tables, charts, modals, and forms as living documentation.
