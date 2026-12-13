"use client";

import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import React, { useState } from "react";
import {
  ROLE_FILTERS,
  STATUS_FILTERS,
  type RoleFilter,
  type StatusFilter,
} from "../api/identity.api";

interface UsersFiltersBarProps {
  roleFilter: RoleFilter;
  statusFilter: StatusFilter;
  isFetching: boolean;
  onSearchSubmit: (search: string) => void;
  onRoleChange: (role: RoleFilter) => void;
  onStatusChange: (status: StatusFilter) => void;
}

export default function UsersFiltersBar({
  roleFilter,
  statusFilter,
  isFetching,
  onSearchSubmit,
  onRoleChange,
  onStatusChange,
}: UsersFiltersBarProps) {
  const [searchInput, setSearchInput] = useState("");

  const handleSubmit = (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    onSearchSubmit(searchInput);
  };

  return (
    <div className="space-y-4">
      <form
        onSubmit={handleSubmit}
        className="flex w-full max-w-md gap-2"
      >
        <Input
          value={searchInput}
          onChange={(event) => setSearchInput(event.target.value)}
          placeholder="Search name or email..."
        />
        <Button type="submit" variant="outline" disabled={isFetching}>
          Search
        </Button>
      </form>

      <div className="flex flex-wrap items-center gap-4">
        <div className="flex flex-wrap items-center gap-1.5">
          <span className="me-1 text-xs font-medium text-gray-500 dark:text-gray-400">
            Role:
          </span>
          {ROLE_FILTERS.map((role) => (
            <Button
              key={role}
              type="button"
              size="xs"
              variant={roleFilter === role ? "default" : "outline"}
              onClick={() => onRoleChange(role)}
            >
              {role}
            </Button>
          ))}
        </div>

        <div className="flex flex-wrap items-center gap-1.5">
          <span className="me-1 text-xs font-medium text-gray-500 dark:text-gray-400">
            Status:
          </span>
          {STATUS_FILTERS.map((status) => (
            <Button
              key={status}
              type="button"
              size="xs"
              variant={statusFilter === status ? "default" : "outline"}
              onClick={() => onStatusChange(status)}
            >
              {status}
            </Button>
          ))}
        </div>
      </div>
    </div>
  );
}
