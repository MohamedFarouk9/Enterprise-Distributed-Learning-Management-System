import type { UserStatus } from "@/lib/auth/types";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { syncUserRoles, updateUserStatus } from "../api/identity.api";
import { identityKeys } from "./query-keys";

export function useSyncUserRolesMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ userId, roles }: { userId: string; roles: string[] }) =>
      syncUserRoles(userId, roles),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: identityKeys.usersRoot(),
      });
    },
  });
}

export function useUpdateUserStatusMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ userId, status }: { userId: string; status: UserStatus }) =>
      updateUserStatus(userId, status),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: identityKeys.usersRoot(),
      });
    },
  });
}
