import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import {
  ChevronLeft,
  ChevronRight,
  ChevronsLeft,
  ChevronsRight,
  MoreHorizontal,
} from "lucide-react";
import { type KeyboardEvent, useEffect, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import { Input } from "@/components/shadcn/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/shadcn/ui/select";
import { Separator } from "@/components/shadcn/ui/separator";
import { useIsMobile } from "@/hooks/use-mobile";
import type { AppTable } from "@/lib/table-features";

interface DataTablePaginationProps<TData extends RowData>
  extends React.ComponentProps<"div"> {
  isSelectable?: boolean;
  pageSizeOptions?: number[];
  table: AppTable<TData>;
  totalCount?: number;
}

export function DataTablePagination<TData extends RowData>({
  table,
  pageSizeOptions = [10, 20, 30, 40, 50],
  isSelectable = false,
  className,
  totalCount,
  ...props
}: DataTablePaginationProps<TData>) {
  const pageIndex = table.state.pagination.pageIndex;
  const pageCount = table.getPageCount();
  const isBelowLg = useIsMobile();

  // Local, editable copy of the page number so typing doesn't navigate on every
  // keystroke; committed on Enter or blur. Re-synced when the table page moves
  // (via the nav buttons or a server reload).
  const [pageInput, setPageInput] = useState(String(pageIndex + 1));

  useEffect(() => {
    setPageInput(String(pageIndex + 1));
  }, [pageIndex]);

  const commitPageInput = () => {
    const parsed = Number.parseInt(pageInput, 10);

    if (Number.isNaN(parsed)) {
      setPageInput(String(pageIndex + 1));
      return;
    }

    const clamped = Math.min(Math.max(parsed, 1), Math.max(pageCount, 1));
    setPageInput(String(clamped));
    if (clamped - 1 !== pageIndex) {
      table.setPageIndex(clamped - 1);
    }
  };

  const onPageInputKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
    if (event.key === "Enter") {
      event.preventDefault();
      commitPageInput();
    }
  };

  const selectedCount = table.getFilteredSelectedRowModel().rows.length;
  const filteredCount = table.getFilteredRowModel().rows.length;

  const summary = (
    <div className="text-muted-foreground flex flex-1 items-center gap-2 text-xs whitespace-nowrap">
      <span>Total {totalCount} item(s)</span>
      {isSelectable && selectedCount > 0 && (
        <>
          <Separator className="h-5!" orientation="vertical" />
          <span>
            {selectedCount} of {filteredCount} row(s) selected.
          </span>
        </>
      )}
    </div>
  );

  if (isBelowLg) {
    return (
      <div
        className={cn("flex w-full flex-col gap-2", className)}
        data-slot="data-table-pagination"
        {...props}
      >
        <div
          className="text-muted-foreground flex flex-wrap items-center justify-center gap-x-2 gap-y-1 text-xs"
          data-slot="data-table-pagination-summary"
        >
          <span>Total {totalCount} item(s)</span>
          {isSelectable && selectedCount > 0 && (
            <span>
              {selectedCount} of {filteredCount} row(s) selected.
            </span>
          )}
          <DropdownMenu>
            <DropdownMenuTrigger
              render={
                <Button
                  aria-label="More pagination options"
                  className="size-8"
                  size="icon"
                  variant="outline"
                />
              }
            >
              <MoreHorizontal />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem
                disabled={!table.getCanPreviousPage()}
                onClick={() => table.setPageIndex(0)}
              >
                <ChevronsLeft className="rtl:rotate-180" />
                First page
              </DropdownMenuItem>
              <DropdownMenuItem
                disabled={!table.getCanNextPage()}
                onClick={() => table.setPageIndex(table.getPageCount() - 1)}
              >
                <ChevronsRight className="rtl:rotate-180" />
                Last page
              </DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuGroup>
                <DropdownMenuLabel>Items per page</DropdownMenuLabel>
                <DropdownMenuRadioGroup
                  onValueChange={(value) => table.setPageSize(Number(value))}
                  value={`${table.state.pagination.pageSize}`}
                >
                  {pageSizeOptions.map((pageSize) => (
                    <DropdownMenuRadioItem key={pageSize} value={`${pageSize}`}>
                      {pageSize}
                    </DropdownMenuRadioItem>
                  ))}
                </DropdownMenuRadioGroup>
              </DropdownMenuGroup>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
        <div
          className="flex w-full items-center gap-2"
          data-slot="data-table-pagination-pages"
        >
          <Button
            aria-label="Go to previous page"
            className="size-8"
            disabled={!table.getCanPreviousPage()}
            onClick={() => table.previousPage()}
            size="icon"
            variant="outline"
          >
            <ChevronLeft className="rtl:rotate-180" />
          </Button>
          <span className="flex-1 text-center text-sm tabular-nums">
            Page {pageIndex + 1} of {Math.max(pageCount, 1)}
          </span>
          <Button
            aria-label="Go to next page"
            className="size-8"
            disabled={!table.getCanNextPage()}
            onClick={() => table.nextPage()}
            size="icon"
            variant="outline"
          >
            <ChevronRight className="rtl:rotate-180" />
          </Button>
        </div>
      </div>
    );
  }

  return (
    <div
      className={cn(
        "flex w-full flex-wrap items-center justify-between gap-4 p-1 md:flex-row md:gap-8",
        className
      )}
      data-slot="data-table-pagination"
      {...props}
    >
      {summary}
      <div className="flex flex-wrap items-center gap-4 lg:gap-6">
        <div className="flex items-center gap-2">
          <p className="text-xs font-medium whitespace-nowrap">
            Items per page
          </p>
          <Select
            onValueChange={(value) => {
              table.setPageSize(Number(value));
            }}
            value={`${table.state.pagination.pageSize}`}
          >
            <SelectTrigger
              aria-label="Items per page"
              className="h-8 w-18 data-size:h-8"
            >
              <SelectValue placeholder={table.state.pagination.pageSize} />
            </SelectTrigger>
            <SelectContent side="top">
              {pageSizeOptions.map((pageSize) => (
                <SelectItem key={pageSize} value={`${pageSize}`}>
                  {pageSize}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <Separator className="hidden sm:block" orientation="vertical" />
        <div className="flex items-center gap-2 text-xs font-medium whitespace-nowrap">
          <span>Page</span>
          <Input
            aria-label="Page number"
            className="h-8 w-10 text-center"
            inputMode="numeric"
            onBlur={commitPageInput}
            onChange={(event) => setPageInput(event.target.value)}
            onKeyDown={onPageInputKeyDown}
            value={pageInput}
          />
          <span>of {Math.max(pageCount, 1)}</span>
        </div>
        <div className="flex items-center gap-2">
          <Button
            aria-label="Go to first page"
            className="hidden size-8 lg:flex"
            disabled={!table.getCanPreviousPage()}
            onClick={() => table.setPageIndex(0)}
            size="icon"
            variant="outline"
          >
            <ChevronsLeft className="rtl:rotate-180" />
          </Button>
          <Button
            aria-label="Go to previous page"
            className="size-8"
            disabled={!table.getCanPreviousPage()}
            onClick={() => table.previousPage()}
            size="icon"
            variant="outline"
          >
            <ChevronLeft className="rtl:rotate-180" />
          </Button>
          <Button
            aria-label="Go to next page"
            className="size-8"
            disabled={!table.getCanNextPage()}
            onClick={() => table.nextPage()}
            size="icon"
            variant="outline"
          >
            <ChevronRight className="rtl:rotate-180" />
          </Button>
          <Button
            aria-label="Go to last page"
            className="hidden size-8 lg:flex"
            disabled={!table.getCanNextPage()}
            onClick={() => table.setPageIndex(table.getPageCount() - 1)}
            size="icon"
            variant="outline"
          >
            <ChevronsRight className="rtl:rotate-180" />
          </Button>
        </div>
      </div>
    </div>
  );
}
