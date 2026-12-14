import FeatureFlagsView from "@/features/governance/components/feature-flags-view";
import { getInitialFeatureFlags } from "@/features/governance/server/get-feature-flags";
import { fetchCurrentUser } from "@/lib/auth/server";
import type { Metadata } from "next";
import { redirect } from "next/navigation";

export const metadata: Metadata = {
  title: "AI & Feature Flags | Enterprise LMS Admin",
  description:
    "Global and per-feature AI kill-switch controls backed by Laravel Governance.",
};

export default async function AdminFeatureFlagsPage() {
  const user = await fetchCurrentUser();

  if (!user) {
    redirect("/api/auth/clear");
  }

  if (!user.permissions.includes("governance.flags.toggle")) {
    redirect("/?forbidden=1");
  }

  const { flags, error } = await getInitialFeatureFlags();

  return <FeatureFlagsView initialFlags={flags} initialError={error} />;
}
