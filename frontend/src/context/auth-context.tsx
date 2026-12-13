"use client";

import type { AuthUser } from "@/lib/auth/types";
import { useRouter } from "next/navigation";
import React, { createContext, useCallback, useContext, useMemo } from "react";

interface AuthContextValue {
  user: AuthUser;
  hasRole: (role: string) => boolean;
  hasPermission: (permission: string) => boolean;
  signOut: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

export function AuthProvider({
  initialUser,
  children,
}: {
  initialUser: AuthUser;
  children: React.ReactNode;
}) {
  const router = useRouter();

  const hasRole = useCallback(
    (role: string) => initialUser.roles.includes(role),
    [initialUser.roles],
  );

  const hasPermission = useCallback(
    (permission: string) => initialUser.permissions.includes(permission),
    [initialUser.permissions],
  );

  const signOut = useCallback(async () => {
    await fetch("/api/auth/logout", { method: "POST" });
    router.replace("/signin");
    router.refresh();
  }, [router]);

  const value = useMemo(
    () => ({
      user: initialUser,
      hasRole,
      hasPermission,
      signOut,
    }),
    [initialUser, hasRole, hasPermission, signOut],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);

  if (!context) {
    throw new Error("useAuth must be used inside an AuthProvider");
  }

  return context;
}
