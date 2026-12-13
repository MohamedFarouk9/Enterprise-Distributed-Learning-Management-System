import type { UsersQueryFilters } from "../api/identity.api";

export const identityKeys = {
  all: ["identity"] as const,
  usersRoot: () => [...identityKeys.all, "users"] as const,
  users: (filters: UsersQueryFilters) =>
    [...identityKeys.usersRoot(), filters] as const,
  roles: () => [...identityKeys.all, "roles"] as const,
};
