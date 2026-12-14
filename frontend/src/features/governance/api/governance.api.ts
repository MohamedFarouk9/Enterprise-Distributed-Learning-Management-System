import { apiRequest } from "@/lib/api/client";

export interface FeatureFlagItem {
  id: string;
  key: string;
  name: string;
  description: string | null;
  is_enabled: boolean;
  effective_enabled: boolean;
  parent_key: string | null;
  updated_by: string | null;
  updated_at: string | null;
}

export interface FeatureFlagsResponse {
  data: FeatureFlagItem[];
  effective_map: Record<string, boolean>;
}

export async function fetchFeatureFlags(): Promise<FeatureFlagsResponse> {
  return apiRequest<FeatureFlagsResponse>("/api/v1/governance/flags");
}

export async function toggleFeatureFlag(
  key: string,
  isEnabled: boolean,
): Promise<FeatureFlagItem> {
  const payload = await apiRequest<{ flag: FeatureFlagItem }>(
    `/api/v1/governance/flags/${encodeURIComponent(key)}`,
    {
      method: "PATCH",
      body: JSON.stringify({ is_enabled: isEnabled }),
    },
  );
  return payload.flag;
}
