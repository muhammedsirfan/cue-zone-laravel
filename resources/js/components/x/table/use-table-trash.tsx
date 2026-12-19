import { router } from "@inertiajs/react";
import { RotateCcw, Trash2 } from "lucide-react";
import { useMemo } from "react";
import { withAllTab } from "./use-table-panels";
import type {
  XDataTableAction,
  XDataTableRow,
  XDataTableTab,
} from "./x-data-table-type";

type UseTableTrashOptions<T extends XDataTableRow> = {
  restoreUrl?: (row: T) => string;
  tabs: XDataTableTab[];
  serverTab: Record<string, string | string[]>;
};

/**
 * Adds a Trash tab (the `trashed=only` filter) when the table can restore rows,
 * and swaps the row actions for Restore while it is open.
 */
export function useTableTrash<T extends XDataTableRow>({
  restoreUrl,
  tabs,
  serverTab,
}: UseTableTrashOptions<T>) {
  const inTrash = restoreUrl !== undefined && serverTab.trashed === "only";

  const allTabs = useMemo<XDataTableTab[]>(
    () =>
      restoreUrl
        ? [
            ...withAllTab(tabs),
            {
              filter: { id: "trashed", value: "only" },
              icon: <Trash2 className="h-3.5 w-3.5" />,
              label: "Trash",
            },
          ]
        : tabs,
    [restoreUrl, tabs]
  );

  const actions = useMemo<XDataTableAction<T>[] | undefined>(
    () =>
      inTrash && restoreUrl
        ? [
            {
              action: "custom",
              icon: <RotateCcw className="h-4 w-4" />,
              name: "Restore",
              onClick: (row) =>
                router.patch(restoreUrl(row), {}, { preserveScroll: true }),
            },
          ]
        : undefined,
    [inTrash, restoreUrl]
  );

  return { actions, inTrash, tabs: allTabs };
}
