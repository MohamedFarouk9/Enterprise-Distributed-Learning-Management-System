"use client";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import {
  Table,
  TableBody,
  TableCell,
  TableHeader,
  TableRow,
} from "@/components/ui/table";
import type { AdminUserItem } from "@/lib/auth/types";

interface UsersTableProps {
  users: AdminUserItem[];
  currentUserId: string;
  isFetching: boolean;
  canAssignRoles: boolean;
  canSuspendUsers: boolean;
  pendingStatusUserId: string | null;
  onManageRoles: (user: AdminUserItem) => void;
  onToggleStatus: (user: AdminUserItem) => void;
}

function getInitials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return "U";
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function formatDate(isoDate: string | null): string {
  if (!isoDate) return "—";
  return new Date(isoDate).toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
  });
}

export default function UsersTable({
  users,
  currentUserId,
  isFetching,
  canAssignRoles,
  canSuspendUsers,
  pendingStatusUserId,
  onManageRoles,
  onToggleStatus,
}: UsersTableProps) {
  return (
    <div className="overflow-x-auto">
      <Table>
        <TableHeader className="border-b border-gray-100 dark:border-white/5">
          <TableRow>
            <TableCell
              isHeader
              className="px-5 py-3 text-start text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              User
            </TableCell>
            <TableCell
              isHeader
              className="px-5 py-3 text-start text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              Roles
            </TableCell>
            <TableCell
              isHeader
              className="px-5 py-3 text-start text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              Status
            </TableCell>
            <TableCell
              isHeader
              className="px-5 py-3 text-start text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              Joined
            </TableCell>
            <TableCell
              isHeader
              className="px-5 py-3 text-end text-xs font-medium text-gray-500 dark:text-gray-400"
            >
              Actions
            </TableCell>
          </TableRow>
        </TableHeader>

        <TableBody className="divide-y divide-gray-100 dark:divide-white/5">
          {users.length === 0 ? (
            <TableRow>
              <TableCell
                colSpan={5}
                className="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400"
              >
                {isFetching
                  ? "Loading users..."
                  : "No users matched your filters."}
              </TableCell>
            </TableRow>
          ) : (
            users.map((user) => {
              const isSelf = user.id === currentUserId;
              const isSuspended = user.status === "suspended";
              const isUpdating = pendingStatusUserId === user.id;

              return (
                <TableRow key={user.id}>
                  <TableCell className="px-5 py-4 text-start">
                    <div className="flex items-center gap-3">
                      <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                        {getInitials(user.name)}
                      </span>
                      <div>
                        <div className="flex items-center gap-2">
                          <span className="text-sm font-medium text-gray-800 dark:text-white/90">
                            {user.name}
                          </span>
                          {isSelf && (
                            <Badge variant="light" color="info" size="sm">
                              You
                            </Badge>
                          )}
                        </div>
                        <span className="block text-xs text-gray-500 dark:text-gray-400">
                          {user.email}
                        </span>
                      </div>
                    </div>
                  </TableCell>

                  <TableCell className="px-5 py-4 text-start">
                    <div className="flex flex-wrap gap-1.5">
                      {user.roles.map((role) => (
                        <Badge
                          key={role}
                          variant="light"
                          color={role === "admin" ? "primary" : "gray"}
                          size="sm"
                        >
                          {role}
                        </Badge>
                      ))}
                    </div>
                  </TableCell>

                  <TableCell className="px-5 py-4 text-start">
                    <Badge
                      variant="light"
                      color={isSuspended ? "error" : "success"}
                      size="sm"
                    >
                      {user.status}
                    </Badge>
                  </TableCell>

                  <TableCell className="px-5 py-4 text-start text-sm text-gray-500 dark:text-gray-400">
                    {formatDate(user.created_at)}
                  </TableCell>

                  <TableCell className="px-5 py-4 text-end">
                    <div className="inline-flex items-center gap-2">
                      {canAssignRoles && (
                        <Button
                          type="button"
                          size="xs"
                          variant="outline"
                          onClick={() => onManageRoles(user)}
                        >
                          Manage Roles
                        </Button>
                      )}
                      {canSuspendUsers && (
                        <Button
                          type="button"
                          size="xs"
                          variant={isSuspended ? "outline" : "destructive"}
                          disabled={isUpdating}
                          onClick={() => onToggleStatus(user)}
                        >
                          {isUpdating
                            ? "Updating..."
                            : isSuspended
                              ? "Activate"
                              : "Suspend"}
                        </Button>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              );
            })
          )}
        </TableBody>
      </Table>
    </div>
  );
}
