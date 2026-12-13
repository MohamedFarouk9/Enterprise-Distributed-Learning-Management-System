import type { PaginatedUsers } from "@/lib/auth/types";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { fetchUsers, type UsersQueryFilters } from "../api/identity.api";
import { identityKeys } from "./query-keys";

function isDefaultFirstPage(filters: UsersQueryFilters): boolean {
  return (
    filters.page === 1 &&
    filters.role === "all" &&
    filters.status === "all" &&
    filters.search.trim() === ""
  );
}

export function useUsersQuery(
  filters: UsersQueryFilters,
  initialData?: PaginatedUsers,
) {
  return useQuery({
    queryKey: identityKeys.users(filters),
    queryFn: () => fetchUsers(filters),
    initialData:
      initialData && isDefaultFirstPage(filters) ? initialData : undefined,
    placeholderData: keepPreviousData,
  });
}
