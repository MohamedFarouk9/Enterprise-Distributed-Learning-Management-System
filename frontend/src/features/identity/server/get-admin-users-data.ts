import { backendFetch } from "@/lib/auth/server";
import type { PaginatedUsers, RoleItem } from "@/lib/auth/types";

const EMPTY_USERS: PaginatedUsers = {
  data: [],
  meta: {
    current_page: 1,
    per_page: 10,
    total: 0,
    last_page: 1,
  },
};

export async function getAdminUsersInitialData(): Promise<{
  roles: RoleItem[];
  users: PaginatedUsers;
  error: string | null;
}> {
  try {
    const [rolesRes, usersRes] = await Promise.all([
      backendFetch("/api/v1/identity/roles"),
      backendFetch("/api/v1/identity/users?per_page=10"),
    ]);

    if (!rolesRes.ok || !usersRes.ok) {
      return {
        roles: [],
        users: EMPTY_USERS,
        error: "Unable to load users or roles from Laravel API.",
      };
    }

    const rolesJson = (await rolesRes.json()) as { data?: RoleItem[] };
    const usersJson = (await usersRes.json()) as PaginatedUsers;

    return {
      roles: rolesJson.data ?? [],
      users: usersJson.data ? usersJson : EMPTY_USERS,
      error: null,
    };
  } catch {
    return {
      roles: [],
      users: EMPTY_USERS,
      error: "Backend API is unreachable. Ensure Laravel is running on port 8000.",
    };
  }
}
