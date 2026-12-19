"use client";

import { router } from "@inertiajs/react";
import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import {
  ChevronDown,
  ChevronUp,
  Filter,
  Loader2,
  RefreshCw,
  Search,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Input } from "@/components/shadcn/ui/input";
import { DataTableDateFilter } from "@/components/vendor/data-table/data-table-date-filter";
import { DataTableFacetedFilter } from "@/components/vendor/data-table/data-table-faceted-filter";
import { DataTableFilterChips } from "@/components/vendor/data-table/data-table-filter-chips";
import { DataTableFilterSheet } from "@/components/vendor/data-table/data-table-filter-sheet";
import { DataTableSliderFilter } from "@/components/vendor/data-table/data-table-slider-filter";
import { useIsMobile } from "@/hooks/use-mobile";
import { useTableRefreshing } from "@/hooks/use-table-refreshing";
import { isActiveFilterValue } from "@/lib/data-table";
import type { AppColumn, AppTable } from "@/lib/table-features";

interface DataTableToolbarProps<TData extends RowData>
  extends React.ComponentProps<"div"> {
  activeFilterCount?: number;
  /** Deferred prop key of the table, enabling the refresh button + spinner. */
  propKey?: string;
  /** Index route the phone filter sheet asks for its result count. */
  routeUrl?: string;
  table: AppTable<TData>;
}

export function DataTableToolbar<TData extends RowData>({
  table,
  children,
  className,
  activeFilterCount: propActiveFilterCount,
  propKey,
  routeUrl,
  ...props
}: DataTableToolbarProps<TData>) {
  const refreshing = useTableRefreshing(propKey);
  const isPhone = useIsMobile(768);

  const onRefresh = useCallback(() => {
    if (!propKey) {
      return;
    }
    router.reload({ only: [propKey] });
  }, [propKey]);
  const [showFilters, setShowFilters] = useState(false);
  const [sheetOpen, setSheetOpen] = useState(false);
  const globalFilter = table.state.globalFilter as string;

  const columns = useMemo(
    () => table.getAllColumns().filter((column) => column.getCanFilter()),
    [table]
  );

  const activeFilterCount =
    propActiveFilterCount ??
    table.state.columnFilters.filter((filter) =>
      isActiveFilterValue(filter.value)
    ).length;

  const searchField = (
    <div
      className="relative w-full sm:max-w-sm sm:flex-1"
      data-slot="data-table-toolbar-search"
    >
      <Search className="text-muted-foreground pointer-events-none absolute inset-y-0 start-2 my-auto size-4" />
      <Input
        className="ps-8 pe-8"
        onChange={(event) => table.setGlobalFilter(event.target.value)}
        placeholder="Search all columns..."
        value={globalFilter ?? ""}
      />
      {globalFilter && !refreshing && (
        <button
          aria-label="Clear search"
          className="text-muted-foreground hover:text-foreground absolute inset-y-0 end-2 flex items-center"
          onClick={() => table.setGlobalFilter("")}
          type="button"
        >
          <X className="size-4" />
        </button>
      )}
      {refreshing && (
        <Loader2
          aria-label="Refreshing"
          className="text-muted-foreground pointer-events-none absolute inset-y-0 end-2 my-auto size-4 animate-spin"
        />
      )}
    </div>
  );

  const refreshButton = propKey ? (
    <Button
      aria-label="Refresh table"
      className="h-8"
      disabled={refreshing}
      onClick={onRefresh}
      size="icon"
      variant="outline"
    >
      <RefreshCw className={cn("size-4", refreshing && "animate-spin")} />
    </Button>
  ) : null;

  const filtersButton = (
    <Button
      aria-haspopup={isPhone ? "dialog" : undefined}
      className={cn(
        "h-8",
        !isPhone && showFilters && "bg-accent",
        isPhone && "flex-1"
      )}
      onClick={() =>
        isPhone ? setSheetOpen(true) : setShowFilters(!showFilters)
      }
      size="sm"
      variant="outline"
    >
      <Filter className="size-4" />
      Filters
      {activeFilterCount > 0 && (
        <Badge className="px-1 font-normal" variant="secondary">
          {activeFilterCount}
        </Badge>
      )}
      {!isPhone &&
        (showFilters ? (
          <ChevronUp className="size-4" />
        ) : (
          <ChevronDown className="size-4" />
        ))}
    </Button>
  );

  return (
    <>
      <div
        aria-orientation="horizontal"
        className={cn("flex w-full flex-col gap-2", className)}
        data-slot="data-table-toolbar"
        role="toolbar"
        {...props}
      >
        {isPhone ? (
          <>
            {searchField}
            <div
              className="flex w-full flex-nowrap items-center gap-2"
              data-slot="data-table-toolbar-actions"
            >
              {filtersButton}
              {refreshButton}
              {children}
            </div>
          </>
        ) : (
          <div className="flex w-full flex-wrap items-center gap-2">
            {searchField}
            <div
              className="flex flex-wrap items-center gap-2 sm:ms-auto"
              data-slot="data-table-toolbar-controls"
            >
              {refreshButton}
              {children}
              {filtersButton}
            </div>
          </div>
        )}

        {/* Inline filters from md up; phones use the sheet below */}
        {!isPhone && showFilters && columns.length > 0 && (
          <div
            className="flex flex-1 flex-wrap items-center gap-2 rounded-md border p-2"
            data-slot="data-table-toolbar-filters"
          >
            <p className="text-muted-foreground text-xs">Filter by:</p>
            {columns.map((column) => (
              <DataTableToolbarFilter column={column} key={column.id} />
            ))}
          </div>
        )}
      </div>
      <DataTableFilterChips table={table} />
      {isPhone && (
        <DataTableFilterSheet
          onOpenChange={setSheetOpen}
          open={sheetOpen}
          propKey={propKey}
          routeUrl={routeUrl}
          table={table}
        />
      )}
    </>
  );
}

type DataTableToolbarFilterProps<TData extends RowData> = {
  column: AppColumn<TData>;
};

function DataTableToolbarFilter<TData extends RowData>({
  column,
}: DataTableToolbarFilterProps<TData>) {
  const columnMeta = column.columnDef.meta;

  const onFilterRender = useCallback(() => {
    const variant = columnMeta?.variant ?? "text";

    switch (variant) {
      case "text": {
        const textValue = (column.getFilterValue() as string) ?? "";
        return (
          <div className="relative">
            <Input
              className="h-8 w-40 pe-8 lg:w-56"
              onChange={(event) => column.setFilterValue(event.target.value)}
              placeholder={
                columnMeta?.placeholder ?? columnMeta?.label ?? column.id
              }
              value={textValue}
            />
            {textValue && (
              <button
                className="text-muted-foreground hover:text-foreground absolute end-2 top-2 h-4 w-4"
                onClick={() => column.setFilterValue("")}
                type="button"
              >
                <X className="size-4" />
              </button>
            )}
          </div>
        );
      }

      case "number": {
        const numberValue = (column.getFilterValue() as string) ?? "";
        return (
          <div className="relative">
            <Input
              className={cn("h-8 w-30 pe-8", columnMeta?.unit && "pe-8")}
              inputMode="numeric"
              onChange={(event) => column.setFilterValue(event.target.value)}
              placeholder={
                columnMeta?.placeholder ?? columnMeta?.label ?? column.id
              }
              type="number"
              value={numberValue}
            />
            {numberValue === "" ? null : (
              <button
                className="text-muted-foreground hover:text-foreground absolute end-2 top-2 h-4 w-4"
                onClick={() => column.setFilterValue("")}
                type="button"
              >
                <X className="size-4" />
              </button>
            )}
            {columnMeta?.unit && (
              <span className="bg-accent text-muted-foreground absolute end-0 top-0 bottom-0 flex items-center rounded-e-md px-2 text-sm">
                {columnMeta.unit}
              </span>
            )}
          </div>
        );
      }

      case "range":
        return (
          <DataTableSliderFilter
            column={column}
            title={columnMeta?.label ?? column.id}
          />
        );

      case "date":
      case "dateRange":
        return (
          <DataTableDateFilter
            column={column}
            multiple={variant === "dateRange"}
            title={columnMeta?.label ?? column.id}
          />
        );

      case "select":
      case "multiSelect":
        return (
          <DataTableFacetedFilter
            column={column}
            multiple={variant === "multiSelect"}
            options={columnMeta?.options ?? []}
            title={columnMeta?.label ?? column.id}
          />
        );

      default: {
        const defaultValue = (column.getFilterValue() as string) ?? "";
        return (
          <div className="relative">
            <Input
              className="h-8 w-40 pe-8 lg:w-56"
              onChange={(event) => column.setFilterValue(event.target.value)}
              placeholder={
                columnMeta?.placeholder ?? columnMeta?.label ?? column.id
              }
              value={defaultValue}
            />
            {defaultValue && (
              <button
                className="text-muted-foreground hover:text-foreground absolute end-2 top-2 h-4 w-4"
                onClick={() => column.setFilterValue("")}
                type="button"
              >
                <X className="size-4" />
              </button>
            )}
          </div>
        );
      }
    }
  }, [column, columnMeta]);

  return onFilterRender();
}
