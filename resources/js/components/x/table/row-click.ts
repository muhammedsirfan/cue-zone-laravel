import { router } from "@inertiajs/react";
import type { RowData } from "@tanstack/react-table";
import type * as React from "react";
import type {
  XDataTableAction,
  XDataTableActionRoutes,
} from "./x-data-table-type";

const PREFETCH_HOVER_DELAY_MS = 75;

/**
 * Elements that own their own click. A click starting inside one of these never
 * navigates the row: the selection checkbox, every inline-editable cell, the
 * row-action buttons and the drag handle all live inside a row but mean
 * something other than "open this record".
 *
 * `[data-no-row-click]` is the escape hatch for anything a selector cannot
 * describe — put it on the outermost element of a custom cell.
 */
const INTERACTIVE_SELECTOR = [
  "a",
  "button",
  "input",
  "select",
  "textarea",
  "label",
  '[role="checkbox"]',
  '[role="switch"]',
  '[role="menuitem"]',
  '[contenteditable="true"]',
  "[data-no-row-click]",
].join(", ");

function isInteractiveTarget(target: EventTarget | null): boolean {
  return (
    target instanceof Element && target.closest(INTERACTIVE_SELECTOR) !== null
  );
}

/**
 * True while text is selected. Dragging across a cell to copy an id ends in a
 * click on the row, which would otherwise navigate away from the selection.
 */
function hasTextSelection(): boolean {
  const selection = window.getSelection();

  return selection !== null && !selection.isCollapsed;
}

/**
 * Where a row click should go, or `null` when the row is not clickable.
 *
 * Deliberately the same resolution the row-action buttons use, so the row and
 * its icon can never disagree. The "view" target wins: an explicit `url`
 * builder on the action, then `actionRoutes.view`, then the conventional
 * `{index path}/{route key}`. A table with no view target falls back to its
 * "edit" target the same way (`/edit` suffix), but only for a user who may
 * update, since the edit button is hidden from everyone else. An action that
 * is hidden for this row, or that runs its own `onClick`, leaves the row
 * inert — its click is not a navigation anyone can predict.
 */
export function resolveRowHref<T extends RowData>({
  actionRoutes,
  actions,
  canUpdate = false,
  identity,
  row,
}: {
  actionRoutes?: XDataTableActionRoutes<T>;
  actions?: XDataTableAction<T>[];
  canUpdate?: boolean;
  /** The row's route key — its uuid, or its id when it has no uuid. */
  identity: string;
  row: T;
}): string | null {
  const viewAction = actions?.find((action) => action.action === "view");

  if (viewAction || actionRoutes?.view) {
    return actionHref(viewAction, actionRoutes?.view, row, identity, "");
  }

  const editAction = actions?.find((action) => action.action === "edit");

  if (canUpdate && (editAction || actionRoutes?.edit)) {
    return actionHref(editAction, actionRoutes?.edit, row, identity, "/edit");
  }

  return null;
}

function actionHref<T extends RowData>(
  action: XDataTableAction<T> | undefined,
  route: ((row: T) => string) | undefined,
  row: T,
  identity: string,
  urlSuffix: string
): string | null {
  if (action?.onClick !== undefined) {
    return null;
  }

  if (action?.show !== undefined && !action.show(row)) {
    return null;
  }

  return (
    action?.url?.(row) ??
    route?.(row) ??
    `${window.location.pathname}/${identity}${urlSuffix}`
  );
}

/**
 * Row attributes that turn a `<tr>` into a link to `href`.
 *
 * The handler goes on the row rather than wrapping the cells in an anchor: an
 * `<a>` around `<td>`s is invalid HTML, and it would break the sticky offsets
 * column pinning writes onto the cells. The row is intentionally not focusable
 * — the "view" row-action button stays the keyboard and screen-reader path, so
 * there is no second tab stop on every row.
 */
export function rowClickProps(href: string): React.ComponentProps<"tr"> {
  let prefetchTimer: ReturnType<typeof setTimeout> | undefined;

  const cancelPrefetch = () => {
    clearTimeout(prefetchTimer);
    prefetchTimer = undefined;
  };

  return {
    className: "cursor-pointer",
    onClick: (event) => {
      if (isInteractiveTarget(event.target) || hasTextSelection()) {
        return;
      }

      if (event.metaKey || event.ctrlKey) {
        window.open(href, "_blank", "noopener,noreferrer");
        return;
      }

      router.visit(href);
    },
    onMouseEnter: () => {
      if (window.matchMedia?.("(pointer: coarse)").matches) {
        return;
      }

      cancelPrefetch();
      prefetchTimer = setTimeout(() => {
        router.prefetch(href, { method: "get" });
      }, PREFETCH_HOVER_DELAY_MS);
    },
    onMouseLeave: cancelPrefetch,
  };
}
