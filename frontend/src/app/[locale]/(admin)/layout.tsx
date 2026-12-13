import DashboardShell from "@/layout/app-layout/dashboard-shell";
import { fetchCurrentUser } from "@/lib/auth/server";
import { redirect } from "next/navigation";
import React from "react";

export default async function AdminLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const user = await fetchCurrentUser();

  if (!user) {
    // Route through /api/auth/clear so stale HttpOnly cookies are removed before /signin.
    redirect("/api/auth/clear");
  }

  return <DashboardShell user={user}>{children}</DashboardShell>;
}
