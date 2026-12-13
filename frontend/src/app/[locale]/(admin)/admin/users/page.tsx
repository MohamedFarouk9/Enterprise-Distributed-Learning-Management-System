import UsersManagementView from "@/features/identity/components/users-management-view";
import { getAdminUsersInitialData } from "@/features/identity/server/get-admin-users-data";
import { fetchCurrentUser } from "@/lib/auth/server";
import type { Metadata } from "next";
import { redirect } from "next/navigation";

export const metadata: Metadata = {
  title: "Users & Roles | Enterprise LMS Admin",
  description:
    "Manage platform users, granular RBAC roles, and account status.",
};

export default async function AdminUsersPage() {
  const user = await fetchCurrentUser();

  if (!user) {
    redirect("/api/auth/clear");
  }

  if (!user.permissions.includes("identity.users.view")) {
    redirect("/?forbidden=1");
  }

  const { roles, users, error } = await getAdminUsersInitialData();

  return (
    <UsersManagementView
      currentUser={user}
      initialRoles={roles}
      initialUsers={users}
      initialError={error}
    />
  );
}
