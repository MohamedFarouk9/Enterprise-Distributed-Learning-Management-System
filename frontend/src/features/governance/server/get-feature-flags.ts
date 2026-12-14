import { backendFetch } from "@/lib/auth/server";
import type { FeatureFlagsResponse } from "../api/governance.api";

const EMPTY_FLAGS: FeatureFlagsResponse = {
  data: [],
  effective_map: {},
};

export async function getInitialFeatureFlags(): Promise<{
  flags: FeatureFlagsResponse;
  error: string | null;
}> {
  try {
    const response = await backendFetch("/api/v1/governance/flags");

    if (!response.ok) {
      return {
        flags: EMPTY_FLAGS,
        error: "Unable to load feature flags from Laravel API.",
      };
    }

    const payload = (await response.json()) as FeatureFlagsResponse;

    return {
      flags: payload.data ? payload : EMPTY_FLAGS,
      error: null,
    };
  } catch {
    return {
      flags: EMPTY_FLAGS,
      error: "Backend API is unreachable. Ensure Laravel is running on port 8000.",
    };
  }
}
