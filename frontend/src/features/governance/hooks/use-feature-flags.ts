import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import {
  fetchFeatureFlags,
  toggleFeatureFlag,
  type FeatureFlagsResponse,
} from "../api/governance.api";

export const governanceKeys = {
  all: ["governance"] as const,
  flags: () => [...governanceKeys.all, "flags"] as const,
};

export function useFeatureFlagsQuery(initialData?: FeatureFlagsResponse) {
  return useQuery({
    queryKey: governanceKeys.flags(),
    queryFn: fetchFeatureFlags,
    initialData,
  });
}

export function useToggleFeatureFlagMutation() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ key, isEnabled }: { key: string; isEnabled: boolean }) =>
      toggleFeatureFlag(key, isEnabled),
    onSuccess: async () => {
      await queryClient.invalidateQueries({
        queryKey: governanceKeys.flags(),
      });
    },
  });
}
