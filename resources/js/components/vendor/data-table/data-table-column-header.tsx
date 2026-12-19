"use client";

import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import {
  ArrowDown,
  ArrowLeftToLine,
  ArrowRightToLine,
  ArrowUp,
  ChevronsUpDown,
  EyeOff,
  PinOff,
} from "lucide-react";
import { Button } from "@/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import type { AppColumn } from "@/lib/table-features";

interface DataTableColumnHeaderProps<TData extends RowData, TValue>
  extends React.ComponentProps<"div"> {
  column: AppColumn<TData, TValue>;
  title: string;
}

export function DataTableColumnHeader<TData extends RowData, TValue>({
  column,
  title,
  className,
  ...props
}: DataTableColumnHeaderProps<TData, TValue>) {
  const canSort = column.getCanSort();
  const canPin = column.getCanPin();

  // Nothing actionable: render a plain label so simple columns stay lightweight.
  if (!(canSort || canPin)) {
    return <div className={cn(className)}>{title}</div>;
  }

  const sortIds = column.columnDef.meta?.sortIds?.length
    ? column.columnDef.meta.sortIds
    : undefined;
  // A combined column sorts by several server ids, none of which need be its own.
  const activeSort = sortIds
    ? column.table.store.state.sorting.find((sort) =>
        sortIds.some((entry) => entry.id === sort.id)
      )
    : undefined;
  let isSorted: false | "asc" | "desc" = column.getIsSorted();
  if (sortIds) {
    isSorted = activeSort ? (activeSort.desc ? "desc" : "asc") : false;
  }
  const isPinned = column.getIsPinned();

  let sortIcon = <ChevronsUpDown className="ms-2 h-4 w-4" />;
  if (isSorted === "desc") {
    sortIcon = <ArrowDown className="ms-2 h-4 w-4" />;
  } else if (isSorted === "asc") {
    sortIcon = <ArrowUp className="ms-2 h-4 w-4" />;
  }

  return (
    <div className={cn("flex items-center gap-1", className)} {...props}>
      <DropdownMenu>
        <DropdownMenuTrigger
          render={
            <Button
              className="data-popup-open:bg-accent -ms-3 h-8 px-3 font-medium"
              size="sm"
              variant="ghost"
            />
          }
        >
          {title}
          {sortIcon}
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
          {canSort && sortIds !== undefined && (
            <>
              {sortIds.flatMap((entry) => [
                <DropdownMenuItem
                  key={`${entry.id}-asc`}
                  onClick={() =>
                    column.table.setSorting([{ desc: false, id: entry.id }])
                  }
                >
                  <ArrowUp className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                  {entry.label}: Asc
                </DropdownMenuItem>,
                <DropdownMenuItem
                  key={`${entry.id}-desc`}
                  onClick={() =>
                    column.table.setSorting([{ desc: true, id: entry.id }])
                  }
                >
                  <ArrowDown className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                  {entry.label}: Desc
                </DropdownMenuItem>,
              ])}
              {isSorted && (
                <DropdownMenuItem onClick={() => column.table.setSorting([])}>
                  <ChevronsUpDown className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                  Reset
                </DropdownMenuItem>
              )}
            </>
          )}
          {canSort && sortIds === undefined && (
            <>
              <DropdownMenuItem onClick={() => column.toggleSorting(false)}>
                <ArrowUp className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                Asc
              </DropdownMenuItem>
              <DropdownMenuItem onClick={() => column.toggleSorting(true)}>
                <ArrowDown className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                Desc
              </DropdownMenuItem>
              {isSorted && (
                <DropdownMenuItem onClick={() => column.clearSorting()}>
                  <ChevronsUpDown className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                  Reset
                </DropdownMenuItem>
              )}
            </>
          )}
          {canPin && (
            <>
              {canSort && <DropdownMenuSeparator />}
              {isPinned !== "start" && (
                <DropdownMenuItem onClick={() => column.pin("start")}>
                  <ArrowLeftToLine className="text-muted-foreground/70 me-2 h-3.5 w-3.5 rtl:rotate-180" />
                  Pin to start
                </DropdownMenuItem>
              )}
              {isPinned !== "end" && (
                <DropdownMenuItem onClick={() => column.pin("end")}>
                  <ArrowRightToLine className="text-muted-foreground/70 me-2 h-3.5 w-3.5 rtl:rotate-180" />
                  Pin to end
                </DropdownMenuItem>
              )}
              {isPinned && (
                <DropdownMenuItem onClick={() => column.pin(false)}>
                  <PinOff className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                  Unpin
                </DropdownMenuItem>
              )}
            </>
          )}
          {column.getCanHide() && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem onClick={() => column.toggleVisibility(false)}>
                <EyeOff className="text-muted-foreground/70 me-2 h-3.5 w-3.5" />
                Hide
              </DropdownMenuItem>
            </>
          )}
        </DropdownMenuContent>
      </DropdownMenu>
    </div>
  );
}
