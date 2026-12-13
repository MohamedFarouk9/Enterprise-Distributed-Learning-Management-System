"use client";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import type {
  AdminUserItem,
  AuthUser,
  PaginatedUsers,
  RoleItem,
  UserStatus,
} from "@/lib/auth/types";
import { useState } from "react";
import type { UsersQueryFilters } from "../api/identity.api";
import { useUpdateUserStatusMutation } from "../hooks/use-user-mutations";
import { useUsersQuery } from "../hooks/use-users";
import ManageRolesDialog from "./manage-roles-dialog";
import UsersFiltersBar from "./users-filters-bar";
import UsersPagination from "./users-pagination";
import UsersTable from "./users-table";

interface UsersManagementViewProps {
  currentUser: AuthUser;
  initialRoles: RoleItem[];
  initialUsers: PaginatedUsers;
  initialError?: string | null;
}

export default function UsersManagementView({
  currentUser,
  initialRoles,
  initialUsers,
  initialError = null,
}: UsersManagementViewProps) {
  const [filters, setFilters] = useState<UsersQueryFilters>({
    page: 1,
    perPage: 10,
    role: "all",
    status: "all",
    search: "",
  });
  const [editingUser, setEditingUser] = useState<AdminUserItem | null>(null);
  const [bannerSuccess, setBannerSuccess] = useState<string | null>(null);

  const usersQuery = useUsersQuery(filters, initialUsers);
  const statusMutation = useUpdateUserStatusMutation();

  const usersData = usersQuery.data ?? initialUsers;
  const bannerError =
    (statusMutation.error instanceof Error
      ? statusMutation.error.message
      : null) ??
    (usersQuery.error instanceof Error ? usersQuery.error.message : null) ??
    initialError;

  const canAssignRoles = currentUser.permissions.includes(
    "identity.roles.assign",
  );
  const canSuspendUsers = currentUser.permissions.includes(
    "identity.users.suspend",
  );

  const handleToggleStatus = async (user: AdminUserItem) => {
    const nextStatus: UserStatus =
      user.status === "active" ? "suspended" : "active";
    setBannerSuccess(null);

    try {
      const updated = await statusMutation.mutateAsync({
        userId: user.id,
        status: nextStatus,
      });
      setBannerSuccess(`${updated.name} is now ${updated.status}.`);
    } catch {
      // Error is exposed cleanly via statusMutation.error
    }
  };

  const pendingStatusUserId = statusMutation.isPending
    ? statusMutation.variables.userId
    : null;

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold text-gray-800 dark:text-white/90">
            Users &amp; Role Management
          </h1>
          <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Manage platform accounts, assign RBAC roles, and enforce instant
            session suspension backed by Laravel 13 &amp; Sanctum.
          </p>
        </div>

        <Badge variant="light" color="primary" size="lg">
          {usersData.meta.total} Total Users
        </Badge>
      </div>

      {bannerError && (
        <Alert variant="destructive">
          <AlertTitle>Action blocked</AlertTitle>
          <AlertDescription>{bannerError}</AlertDescription>
        </Alert>
      )}

      {bannerSuccess && (
        <Alert variant="success">
          <AlertTitle>Success</AlertTitle>
          <AlertDescription>{bannerSuccess}</AlertDescription>
        </Alert>
      )}

      <Card>
        <CardHeader className="gap-4 border-b border-gray-100 pb-5 dark:border-white/5">
          <div>
            <CardTitle>Directory</CardTitle>
            <CardDescription>
              Filter by role or account status, or search by name and email.
            </CardDescription>
          </div>

          <UsersFiltersBar
            roleFilter={filters.role}
            statusFilter={filters.status}
            isFetching={usersQuery.isFetching}
            onSearchSubmit={(search) =>
              setFilters((prev) => ({ ...prev, page: 1, search }))
            }
            onRoleChange={(role) =>
              setFilters((prev) => ({ ...prev, page: 1, role }))
            }
            onStatusChange={(status) =>
              setFilters((prev) => ({ ...prev, page: 1, status }))
            }
          />
        </CardHeader>

        <CardContent className="p-0">
          <UsersTable
            users={usersData.data}
            currentUserId={currentUser.id}
            isFetching={usersQuery.isFetching}
            canAssignRoles={canAssignRoles}
            canSuspendUsers={canSuspendUsers}
            pendingStatusUserId={pendingStatusUserId}
            onManageRoles={(user) => {
              setBannerSuccess(null);
              setEditingUser(user);
            }}
            onToggleStatus={(user) => void handleToggleStatus(user)}
          />

          <UsersPagination
            meta={usersData.meta}
            isFetching={usersQuery.isFetching}
            onPageChange={(page) => setFilters((prev) => ({ ...prev, page }))}
          />
        </CardContent>
      </Card>

      <ManageRolesDialog
        user={editingUser}
        roles={initialRoles}
        onClose={() => setEditingUser(null)}
        onSuccess={(message) => setBannerSuccess(message)}
      />
    </div>
  );
}
