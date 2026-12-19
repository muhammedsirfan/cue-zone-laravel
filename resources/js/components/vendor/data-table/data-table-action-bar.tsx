"use client";

import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import { Loader, X } from "lucide-react";
import { AnimatePresence, motion } from "motion/react";
import * as React from "react";
import * as ReactDOM from "react-dom";
import { Button } from "@/components/shadcn/ui/button";
import { Separator } from "@/components/shadcn/ui/separator";
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/shadcn/ui/tooltip";
import type { AppTable } from "@/lib/table-features";

interface DataTableActionBarProps<TData extends RowData>
  extends React.ComponentProps<typeof motion.div> {
  container?: Element | DocumentFragment | null;
  table: AppTable<TData>;
  visible?: boolean;
}

function DataTableActionBar<TData extends RowData>({
  table,
  visible: visibleProp,
  container: containerProp,
  children,
  className,
  ...props
}: DataTableActionBarProps<TData>) {
  const [mounted, setMounted] = React.useState(false);

  React.useLayoutEffect(() => {
    setMounted(true);
  }, []);

  // v9's `useTable` returns a new instance identity on every render, so the
  // listener is bound once and reads the current table through a ref instead of
  // re-subscribing each time.
  const tableRef = React.useRef(table);
  tableRef.current = table;

  React.useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === "Escape") {
        tableRef.current.toggleAllRowsSelected(false);
      }
    }

    window.addEventListener("keydown", onKeyDown);
    return () => window.removeEventListener("keydown", onKeyDown);
  }, []);

  const inset = mounted
    ? globalThis.document?.querySelector("[data-slot=sidebar-inset], main")
    : null;
  const container =
    containerProp ?? (mounted ? (inset ?? globalThis.document?.body) : null);

  if (!container) {
    return null;
  }

  const visible =
    visibleProp ?? table.getFilteredSelectedRowModel().rows.length > 0;

  return ReactDOM.createPortal(
    <AnimatePresence>
      {visible && (
        <motion.div
          animate={{ opacity: 1, y: 0 }}
          aria-orientation="horizontal"
          className={cn(
            "bg-background text-foreground sticky inset-x-0 bottom-0 z-50 mx-auto mb-2 flex w-fit max-w-[calc(100%-1rem)] flex-wrap items-center justify-center gap-2 rounded-md border px-2 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] shadow-sm",
            className
          )}
          exit={{ opacity: 0, y: 20 }}
          initial={{ opacity: 0, y: 20 }}
          role="toolbar"
          transition={{ duration: 0.2, ease: "easeInOut" }}
          {...props}
        >
          {children}
        </motion.div>
      )}
    </AnimatePresence>,
    container
  );
}

interface DataTableActionBarActionProps
  extends React.ComponentProps<typeof Button> {
  isPending?: boolean;
  tooltip?: string;
}

function DataTableActionBarAction({
  size = "sm",
  tooltip,
  isPending,
  disabled,
  className,
  children,
  ...props
}: DataTableActionBarActionProps) {
  // An icon-only button has no visible text, so the tooltip doubles as its accessible name.
  const accessibleName = tooltip && size === "icon" ? tooltip : undefined;

  const trigger = (
    <Button
      aria-label={accessibleName}
      className={cn(
        "border-secondary bg-secondary/50 hover:bg-secondary/70 gap-1.5 border [&>svg]:size-3.5",
        size === "icon" ? "size-7" : "h-7",
        className
      )}
      disabled={disabled || isPending}
      size={size}
      variant="secondary"
      {...props}
    >
      {isPending ? <Loader className="animate-spin" /> : children}
    </Button>
  );

  if (!tooltip) {
    return trigger;
  }

  return (
    <Tooltip>
      <TooltipTrigger render={trigger as React.ReactElement} />
      <TooltipContent
        className="bg-accent text-foreground border font-semibold dark:bg-zinc-900 [&>span]:hidden"
        sideOffset={6}
      >
        <p>{tooltip}</p>
      </TooltipContent>
    </Tooltip>
  );
}

type DataTableActionBarSelectionProps<TData extends RowData> = {
  table: AppTable<TData>;
};

function DataTableActionBarSelection<TData extends RowData>({
  table,
}: DataTableActionBarSelectionProps<TData>) {
  const onClearSelection = React.useCallback(() => {
    table.toggleAllRowsSelected(false);
  }, [table]);

  return (
    <div className="flex h-7 items-center rounded-md border ps-2.5 pe-1">
      <span className="text-xs whitespace-nowrap">
        {table.getFilteredSelectedRowModel().rows.length} selected
      </span>
      <Separator
        className="ms-2 me-1 data-[orientation=vertical]:h-4"
        orientation="vertical"
      />
      <Tooltip>
        <TooltipTrigger
          render={
            <Button
              className="size-5"
              onClick={onClearSelection}
              size="icon"
              variant="ghost"
            />
          }
        >
          <X className="size-3.5" />
        </TooltipTrigger>
        <TooltipContent
          className="bg-accent text-foreground flex items-center gap-2 border px-2 py-1 font-semibold dark:bg-zinc-900 [&>span]:hidden"
          sideOffset={10}
        >
          <p>Clear selection</p>
          <kbd className="bg-background text-foreground rounded border px-1.5 py-px font-mono text-[0.7rem] font-normal shadow-xs select-none">
            <abbr className="no-underline" title="Escape">
              Esc
            </abbr>
          </kbd>
        </TooltipContent>
      </Tooltip>
    </div>
  );
}

export {
  DataTableActionBar,
  DataTableActionBarAction,
  DataTableActionBarSelection,
};
