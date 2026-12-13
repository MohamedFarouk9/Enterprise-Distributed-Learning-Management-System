export type UserStatus = "active" | "suspended";

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  status: UserStatus;
  roles: string[];
  permissions: string[];
  created_at: string | null;
}

export interface AdminUserItem {
  id: string;
  name: string;
  email: string;
  status: UserStatus;
  roles: string[];
  created_at: string | null;
}

export interface RolePermissionItem {
  slug: string;
  name: string;
  module: string;
}

export interface RoleItem {
  id: string;
  slug: string;
  name: string;
  description: string | null;
  permissions: RolePermissionItem[];
}

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
}

export interface PaginatedUsers {
  data: AdminUserItem[];
  meta: PaginationMeta;
}
