import { apiRequest } from "@/lib/api/client";
import type {
  AdminUserItem,
  PaginatedUsers,
  RoleItem,
  UserStatus,
} from "@/lib/auth/types";

export const ROLE_FILTERS = ["all", "admin", "instructor", "student"] as const;
export const STATUS_FILTERS = ["all", "active", "suspended"] as const;

export type RoleFilter = (typeof ROLE_FILTERS)[number];
export type StatusFilter = (typeof STATUS_FILTERS)[number];

export interface UsersQueryFilters {
  page: number;
  perPage: number;
  role: RoleFilter;
  status: StatusFilter;
  search: string;
}

export async function fetchUsers(
  filters: UsersQueryFilters,
): Promise<PaginatedUsers> {
  const query = new URLSearchParams();
  query.set("per_page", String(filters.perPage));
  query.set("page", String(filters.page));

  if (filters.search.trim() !== "") {
    query.set("search", filters.search.trim());
  }
  if (filters.role !== "all") {
    query.set("role", filters.role);
  }
  if (filters.status !== "all") {
    query.set("status", filters.status);
  }

  return apiRequest<PaginatedUsers>(
    `/api/v1/identity/users?${query.toString()}`,
  );
}

export async function fetchRoles(): Promise<RoleItem[]> {
  const payload = await apiRequest<{ data: RoleItem[] }>(
    "/api/v1/identity/roles",
  );
  return payload.data;
}

export async function syncUserRoles(
  userId: string,
  roles: string[],
): Promise<AdminUserItem> {
  const payload = await apiRequest<{ user: AdminUserItem }>(
    `/api/v1/identity/users/${encodeURIComponent(userId)}/roles`,
    {
      method: "PUT",
      body: JSON.stringify({ roles }),
    },
  );
  return payload.user;
}

export async function updateUserStatus(
  userId: string,
  status: UserStatus,
): Promise<AdminUserItem> {
  const payload = await apiRequest<{ user: AdminUserItem }>(
    `/api/v1/identity/users/${encodeURIComponent(userId)}/status`,
    {
      method: "PATCH",
      body: JSON.stringify({ status }),
    },
  );
  return payload.user;
}
