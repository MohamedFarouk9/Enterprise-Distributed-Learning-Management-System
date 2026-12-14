"use client";

import { Badge } from "@/components/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card";
import { Switch } from "@/components/ui/switch";
import type { FeatureFlagItem } from "../api/governance.api";

interface FlagCardProps {
  flag: FeatureFlagItem;
  isGlobalDisabled: boolean;
  isUpdating: boolean;
  isMaster?: boolean;
  onToggle: (key: string, nextValue: boolean) => void;
}

export default function FlagCard({
  flag,
  isGlobalDisabled,
  isUpdating,
  isMaster = false,
  onToggle,
}: FlagCardProps) {
  const overriddenByMaster =
    !isMaster && isGlobalDisabled && flag.is_enabled && !flag.effective_enabled;

  const badgeColor = flag.effective_enabled
    ? "success"
    : overriddenByMaster
      ? "warning"
      : "error";

  const statusLabel = flag.effective_enabled
    ? "Active"
    : overriddenByMaster
      ? "Paused by Global Kill-Switch"
      : "Disabled";

  return (
    <Card
      className={
        isMaster
          ? "border-brand-300 bg-brand-50/40 dark:border-brand-500/30 dark:bg-brand-500/5"
          : undefined
      }
    >
      <CardHeader className="flex flex-row items-start justify-between gap-4 space-y-0">
        <div className="space-y-1.5">
          <div className="flex flex-wrap items-center gap-2">
            <CardTitle className="text-base">{flag.name}</CardTitle>
            <Badge variant="light" color="gray" size="sm">
              {flag.key}
            </Badge>
          </div>
          {flag.description && (
            <CardDescription>{flag.description}</CardDescription>
          )}
        </div>

        <Switch
          checked={flag.is_enabled}
          disabled={isUpdating}
          aria-label={`Toggle ${flag.name}`}
          onCheckedChange={(checked) => onToggle(flag.key, Boolean(checked))}
        />
      </CardHeader>

      <CardContent className="flex flex-wrap items-center justify-between gap-2 pt-0">
        <Badge variant="light" color={badgeColor} size="sm">
          {statusLabel}
        </Badge>

        {flag.updated_at && (
          <span className="text-xs text-gray-500 dark:text-gray-400">
            Updated{" "}
            {new Date(flag.updated_at).toLocaleString("en-US", {
              month: "short",
              day: "numeric",
              hour: "2-digit",
              minute: "2-digit",
            })}
          </span>
        )}
      </CardContent>
    </Card>
  );
}
