"use client";

import { SidebarInset, SidebarProvider } from "@/components/ui/sidebar";
import { AuthProvider } from "@/context/auth-context";
import AppHeader from "@/layout/app-layout/header";
import AppSidebar from "@/layout/app-layout/sidebar";
import type { AuthUser } from "@/lib/auth/types";
import React from "react";

export default function DashboardShell({
  user,
  children,
}: {
  user: AuthUser;
  children: React.ReactNode;
}) {
  return (
    <AuthProvider initialUser={user}>
      <SidebarProvider>
        <AppSidebar />

        <SidebarInset>
          <AppHeader />

          <div className="mx-auto w-full max-w-(--breakpoint-2xl) p-4 md:p-6">
            {children}
          </div>
        </SidebarInset>
      </SidebarProvider>
    </AuthProvider>
  );
}
