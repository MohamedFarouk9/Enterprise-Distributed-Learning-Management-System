"use client";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from "@/components/ui/dialog";
import type { AdminUserItem, RoleItem } from "@/lib/auth/types";
import { useState } from "react";
import { useSyncUserRolesMutation } from "../hooks/use-user-mutations";

interface ManageRolesDialogProps {
  user: AdminUserItem | null;
  roles: RoleItem[];
  onClose: () => void;
  onSuccess: (message: string) => void;
}

function ManageRolesDialogBody({
  user,
  roles,
  onClose,
  onSuccess,
}: {
  user: AdminUserItem;
  roles: RoleItem[];
  onClose: () => void;
  onSuccess: (message: string) => void;
}) {
  const [selectedRoles, setSelectedRoles] = useState<string[]>(user.roles);
  const [validationError, setValidationError] = useState<string | null>(null);
  const mutation = useSyncUserRolesMutation();

  const toggleRole = (slug: string, checked: boolean) => {
    setValidationError(null);
    setSelectedRoles((prev) => {
      if (checked) {
        return prev.includes(slug) ? prev : [...prev, slug];
      }
      return prev.filter((item) => item !== slug);
    });
  };

  const handleSave = async () => {
    if (selectedRoles.length === 0) {
      setValidationError("Select at least one role.");
      return;
    }

    try {
      const updated = await mutation.mutateAsync({
        userId: user.id,
        roles: selectedRoles,
      });
      onSuccess(`Updated roles for ${updated.name}.`);
      onClose();
    } catch {
      // Error is exposed cleanly via mutation.error
    }
  };

  const displayError =
    validationError ??
    (mutation.error instanceof Error ? mutation.error.message : null);

  return (
    <>
      <DialogHeader>
        <DialogTitle>Manage Roles — {user.name}</DialogTitle>
        <DialogDescription>
          Assign one or more RBAC roles. Changes take effect immediately and
          invalidate the user&apos;s Redis permission cache.
        </DialogDescription>
      </DialogHeader>

      {displayError && (
        <Alert variant="destructive">
          <AlertTitle>Cannot save roles</AlertTitle>
          <AlertDescription>{displayError}</AlertDescription>
        </Alert>
      )}

      <div className="space-y-3 py-2">
        {roles.map((role) => {
          const checked = selectedRoles.includes(role.slug);
          return (
            <label
              key={role.id}
              className="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3 transition-colors hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-white/3"
            >
              <Checkbox
                className="mt-0.5"
                checked={checked}
                onCheckedChange={(value) =>
                  toggleRole(role.slug, Boolean(value))
                }
              />
              <div className="flex-1">
                <div className="flex items-center justify-between gap-2">
                  <span className="text-sm font-medium text-gray-800 dark:text-white/90">
                    {role.name}
                  </span>
                  <Badge variant="light" color="gray" size="sm">
                    {role.permissions.length} perms
                  </Badge>
                </div>
                {role.description && (
                  <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {role.description}
                  </p>
                )}
              </div>
            </label>
          );
        })}
      </div>

      <DialogFooter>
        <Button
          type="button"
          variant="outline"
          onClick={onClose}
          disabled={mutation.isPending}
        >
          Cancel
        </Button>
        <Button
          type="button"
          onClick={() => void handleSave()}
          disabled={mutation.isPending}
        >
          {mutation.isPending ? "Saving..." : "Save Roles"}
        </Button>
      </DialogFooter>
    </>
  );
}

export default function ManageRolesDialog({
  user,
  roles,
  onClose,
  onSuccess,
}: ManageRolesDialogProps) {
  return (
    <Dialog
      open={Boolean(user)}
      onOpenChange={(open) => {
        if (!open) onClose();
      }}
    >
      <DialogContent>
        {user && (
          <ManageRolesDialogBody
            key={user.id}
            user={user}
            roles={roles}
            onClose={onClose}
            onSuccess={onSuccess}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}
