# Frontend Report 01 — Identity Auth BFF, RBAC Shell & Admin Users Dashboard

> **Stack:** Next.js 16.4.6 (App Router) · React 19.3 · TypeScript 5.9 · TanStack Query v5 · TailAdmin UI Primitives  
> **Backend Connected:** Laravel 13 (`Modules\Identity`, Sanctum + RBAC)  
> **Complete Next.js Guide:** [NEXTJS_COMPLETE_GUIDE.md](NEXTJS_COMPLETE_GUIDE.md)

---

## 1. What We Built & End-to-End Request Flow

Instead of letting browser JavaScript store Laravel Sanctum Bearer tokens in `localStorage` (which any XSS script could steal), Next.js acts as a **Backend-for-Frontend (BFF)** security boundary with **ONE Catch-All Proxy** (`/api/v1/[...path]`) and **TanStack Query v5** managing client server state:

```mermaid
sequenceDiagram
    autonumber
    participant Browser as Browser (TanStack Query + React)
    participant Proxy as Next.js src/proxy.ts (Route Guard)
    participant BFF as Next.js BFF (/api/auth/* & /api/v1/[...path])
    participant SC as Next.js Server Components (layout.tsx / page.tsx)
    participant Laravel as Laravel 13 API (/api/v1/identity/*)

    Browser->>BFF: POST /api/auth/login (email, password)
    BFF->>Laravel: POST /api/v1/identity/auth/login
    Laravel-->>BFF: 200 { token: "1|lms_...", user: { roles, permissions } }
    BFF-->>Browser: 200 { user } + Set-Cookie: lms_access_token (HttpOnly, SameSite=Lax)

    Browser->>Proxy: GET /admin/users (sends HttpOnly cookie automatically)
    Proxy->>Proxy: Checks cookie & lms_roles for "admin"
    Proxy->>SC: Allow request through to Server Component
    SC->>Laravel: GET /auth/me + /roles + /users (attaches Bearer token from cookies())
    Laravel-->>SC: 200 JSON (zero browser waterfall!)
    SC-->>Browser: Hydrates UsersManagementView with initialData

    Browser->>BFF: GET /api/v1/identity/users?page=2 (via useUsersQuery + keepPreviousData)
    BFF->>Laravel: Forwards query + HttpOnly Bearer token
    Laravel-->>Browser: 200 Paginated JSON
```

---

## 2. Clean Architecture Highlights

1. **Zero Duplicate Proxy Routes:**
   - Only cookie-mutating endpoints live under `src/app/api/auth/` (`login`, `register`, `logout`, `clear`).
   - All Laravel REST endpoints go through **one catch-all route** at [route.ts](../../frontend/src/app/api/v1/[...path]/route.ts) with an explicit `ALLOWED_PREFIXES` whitelist (`identity`, `governance`, `catalog`, `learning`, `authoring`, `courses`) and path-traversal protection.
2. **TanStack Query v5 for Server State (Zero `useState` API Fetch Boilerplate):**
   - [identity.api.ts](../../frontend/src/features/identity/api/identity.api.ts) → pure typed fetchers calling [client.ts](../../frontend/src/lib/api/client.ts).
   - [query-keys.ts](../../frontend/src/features/identity/hooks/query-keys.ts) → query key factory.
   - [use-users.ts](../../frontend/src/features/identity/hooks/use-users.ts) → `useQuery` with SSR `initialData` + `keepPreviousData`.
   - [use-user-mutations.ts](../../frontend/src/features/identity/hooks/use-user-mutations.ts) → `useMutation` + automatic `invalidateQueries`.
3. **Small, Focused Components (`src/features/identity/components/`):**
   - `users-management-view.tsx` (~115 lines) orchestrates 4 small UI pieces: `users-filters-bar.tsx`, `users-table.tsx`, `users-pagination.tsx`, and `manage-roles-dialog.tsx`.

---

## 3. Complete File-by-File Wiring Map

### Core, Auth & Catch-All BFF
| File | Role |
| :--- | :--- |
| `frontend/src/providers/query-provider.tsx` | Global TanStack `QueryClientProvider` mounted in `[locale]/layout.tsx`. |
| `frontend/src/lib/api/client.ts` | Centralized `apiRequest<T>()` + typed `ApiError`. |
| `frontend/src/lib/auth/types.ts` | Shared TypeScript interfaces (`AuthUser`, `AdminUserItem`, `RoleItem`, `PaginatedUsers`). |
| `frontend/src/lib/auth/constants.ts` | Cookie names (`lms_access_token`, `lms_roles`) and `getBackendApiUrl()`. |
| `frontend/src/lib/auth/server.ts` | `backendFetch()`, `fetchCurrentUser()`, and `HttpOnly` cookie helpers. |
| `frontend/src/proxy.ts` | Auth + `/admin/*` guard chained with `next-intl` routing. |
| `src/app/api/auth/{login,register,logout,clear}/route.ts` | Cookie-mutating auth handlers + stale-cookie loop prevention (`/api/auth/clear`). |
| `src/app/api/v1/[...path]/route.ts` | Single Catch-All BFF proxy for all `/api/v1/*` Laravel modules. |

### TailAdmin Shell, Auth Forms & `/admin/users`
| File | TailAdmin Components Reused & Purpose |
| :--- | :--- |
| `src/context/auth-context.tsx` | Client context hydrated from Server Component `initialUser` (`hasRole`, `hasPermission`, `signOut`). |
| `src/layout/app-layout/dashboard-shell.tsx` | Client shell wrapping `AuthProvider` + `SidebarProvider` + `AppSidebar` + `AppHeader`. |
| `src/app/[locale]/(admin)/layout.tsx` | Server layout enforcing valid Laravel session before rendering shell. |
| `src/layout/header/user-dropdown/index.tsx` | Displays real `user.name`, `user.email`, role `Badge`s, initials avatar, and working Sign Out. |
| `src/layout/app-layout/sidebar/*` + `messages/en.json` | Adds `requiredPermission` filtering and the **Administration -> Users & Roles** menu item. |
| `src/components/others/auth/sign-in/form.tsx` | Wired to `/api/auth/login` with `Alert` error display and 3 one-click demo account fill buttons. |
| `src/components/others/auth/sign-up/*` | Updated Zod password complexity rule (10+ chars, mixed case, number, symbol) and wired to `/api/auth/register`. |
| `src/features/identity/server/get-admin-users-data.ts` | Parallel `Promise.all` server loader for `/roles` and `/users`. |
| `src/app/[locale]/(admin)/admin/users/page.tsx` | Server page verifying `identity.users.view` permission before rendering table. |
| `src/features/identity/components/*` | 5 modular components (`users-management-view`, `users-filters-bar`, `users-table`, `users-pagination`, `manage-roles-dialog`) using TailAdmin `Card`, `Table`, `Badge`, `Button`, `Input`, `Dialog`, `Checkbox`, and `Alert`. |

---

## 4. How to Run & Test Live Locally

### Terminal 1 — Laravel Core API (`backend/`)
```powershell
cd backend
php artisan migrate:fresh --seed
php artisan serve
# Runs on http://127.0.0.1:8000
```

### Terminal 2 — Next.js Frontend (`frontend/`)
```powershell
cd frontend
npm run dev
# Runs on http://localhost:3000
```

### Seeded Demo Accounts (`DatabaseSeeder`)
| Role | Email | Password |
| :--- | :--- | :--- |
| **Admin** | `admin@lms.test` | `AdminPass#2026` |
| **Instructor** | `instructor@lms.test` | `InstructorPass#2026` |
| **Student** | `student@lms.test` | `StudentPass#2026` |
