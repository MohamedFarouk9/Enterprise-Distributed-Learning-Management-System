"use client";

import { Alert, AlertDescription, AlertTitle } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useState } from "react";
import type { FeatureFlagsResponse } from "../api/governance.api";
import {
  useFeatureFlagsQuery,
  useToggleFeatureFlagMutation,
} from "../hooks/use-feature-flags";
import FlagCard from "./flag-card";

interface FeatureFlagsViewProps {
  initialFlags: FeatureFlagsResponse;
  initialError?: string | null;
}

export default function FeatureFlagsView({
  initialFlags,
  initialError = null,
}: FeatureFlagsViewProps) {
  const [bannerSuccess, setBannerSuccess] = useState<string | null>(null);
  const flagsQuery = useFeatureFlagsQuery(initialFlags);
  const toggleMutation = useToggleFeatureFlagMutation();

  const data = flagsQuery.data ?? initialFlags;
  const masterFlag = data.data.find((item) => item.key === "ai.global_enabled");
  const childFlags = data.data.filter(
    (item) => item.key !== "ai.global_enabled",
  );
  const isGlobalDisabled = masterFlag ? !masterFlag.effective_enabled : false;

  const bannerError =
    (toggleMutation.error instanceof Error
      ? toggleMutation.error.message
      : null) ??
    (flagsQuery.error instanceof Error ? flagsQuery.error.message : null) ??
    initialError;

  const handleToggle = async (key: string, nextValue: boolean) => {
    setBannerSuccess(null);

    try {
      const updated = await toggleMutation.mutateAsync({
        key,
        isEnabled: nextValue,
      });
      setBannerSuccess(
        `${updated.name} is now ${updated.is_enabled ? "enabled" : "disabled"}.`,
      );
    } catch {
      // Handled by toggleMutation.error
    }
  };

  const pendingKey = toggleMutation.isPending
    ? toggleMutation.variables.key
    : null;

  return (
    <div className="space-y-6">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-semibold text-gray-800 dark:text-white/90">
            AI Governance &amp; Kill-Switch
          </h1>
          <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Disable all AI capabilities globally or toggle individual AI features
            with zero downtime for the core LMS.
          </p>
        </div>

        <Badge
          variant="light"
          color={isGlobalDisabled ? "error" : "success"}
          size="lg"
        >
          {isGlobalDisabled ? "AI Globally Disabled" : "AI Systems Operational"}
        </Badge>
      </div>

      {bannerError && (
        <Alert variant="destructive">
          <AlertTitle>Action failed</AlertTitle>
          <AlertDescription>{bannerError}</AlertDescription>
        </Alert>
      )}

      {bannerSuccess && (
        <Alert variant="success">
          <AlertTitle>Updated</AlertTitle>
          <AlertDescription>{bannerSuccess}</AlertDescription>
        </Alert>
      )}

      {masterFlag && (
        <FlagCard
          flag={masterFlag}
          isGlobalDisabled={isGlobalDisabled}
          isUpdating={pendingKey === masterFlag.key}
          isMaster
          onToggle={(key, nextValue) => void handleToggle(key, nextValue)}
        />
      )}

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {childFlags.map((flag) => (
          <FlagCard
            key={flag.id}
            flag={flag}
            isGlobalDisabled={isGlobalDisabled}
            isUpdating={pendingKey === flag.key}
            onToggle={(key, nextValue) => void handleToggle(key, nextValue)}
          />
        ))}
      </div>
    </div>
  );
}
