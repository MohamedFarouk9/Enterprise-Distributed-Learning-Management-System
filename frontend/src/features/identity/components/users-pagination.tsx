"use client";

import { Button } from "@/components/ui/button";
import type { PaginationMeta } from "@/lib/auth/types";

interface UsersPaginationProps {
  meta: PaginationMeta;
  isFetching: boolean;
  onPageChange: (page: number) => void;
}

export default function UsersPagination({
  meta,
  isFetching,
  onPageChange,
}: UsersPaginationProps) {
  return (
    <div className="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-white/5">
      <span className="text-xs text-gray-500 dark:text-gray-400">
        Page {meta.current_page} of {meta.last_page} · {meta.total} users
      </span>

      <div className="flex items-center gap-2">
        <Button
          type="button"
          size="xs"
          variant="outline"
          disabled={isFetching || meta.current_page <= 1}
          onClick={() => onPageChange(meta.current_page - 1)}
        >
          Previous
        </Button>
        <Button
          type="button"
          size="xs"
          variant="outline"
          disabled={isFetching || meta.current_page >= meta.last_page}
          onClick={() => onPageChange(meta.current_page + 1)}
        >
          Next
        </Button>
      </div>
    </div>
  );
}
