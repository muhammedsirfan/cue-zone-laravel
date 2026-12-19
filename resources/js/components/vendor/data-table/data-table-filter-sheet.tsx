"use client";

import type { ColumnFiltersState, RowData } from "@tanstack/react-table";
import { useId, useMemo, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Input } from "@/components/shadcn/ui/input";
import { Label } from "@/components/shadcn/ui/label";
import {
  Sheet,
  SheetContent,
  SheetFooter,
  SheetHeader,
  SheetTitle,
} from "@/components/shadcn/ui/sheet";
import { DataTableDateFilter } from "@/components/vendor/data-table/data-table-date-filter";
import { DataTableFacetedFilter } from "@/components/vendor/data-table/data-table-faceted-filter";
import { DataTableSliderFilter } from "@/components/vendor/data-table/data-table-slider-filter";
import {
  type FilterDraft,
  useFilterPreviewCount,
} from "@/hooks/use-filter-preview-count";
import { isActiveFilterValue } from "@/lib/data-table";
import type { AppColumn, AppTable } from "@/lib/table-features";

/** Order-insensitive fingerprint of the filters that narrow the list. */
function signature(filters: ColumnFiltersState): string {
  return JSON.stringify(
    filters
      .filter((filter) => isActiveFilterValue(filter.value))
      .map((filter) => [
        filter.id,
        Array.isArray(filter.value) ? [...filter.value].sort() : filter.value,
      ])
      .sort(([a], [b]) => String(a).localeCompare(String(b)))
  );
}

function resultsLabel(count: number | null, dirty: boolean): string {
  if (!dirty || count === null) {
    return "Apply";
  }
  return `Show ${count} ${count === 1 ? "result" : "results"}`;
}

type StackedFilterProps<TData extends RowData> = {
  column: AppColumn<TData>;
  onChange: (value: unknown) => void;
  value: unknown;
};

function StackedFilter<TData extends RowData>({
  column,
  onChange,
  value,
}: StackedFilterProps<TData>) {
  const id = useId();
  const meta = column.columnDef.meta;
  const title = meta?.label ?? column.id;
  const variant = meta?.variant ?? "text";

  switch (variant) {
    case "range":
      return (
        <DataTableSliderFilter
          column={column}
          layout="stacked"
          onChange={onChange}
          title={title}
          value={value}
        />
      );
    case "date":
    case "dateRange":
      return (
        <DataTableDateFilter
          column={column}
          layout="stacked"
          multiple={variant === "dateRange"}
          onChange={onChange}
          title={title}
          value={value}
        />
      );
    case "select":
    case "multiSelect":
      return (
        <DataTableFacetedFilter
          column={column}
          layout="stacked"
          multiple={variant === "multiSelect"}
          onChange={onChange}
          options={meta?.options ?? []}
          title={title}
          value={value}
        />
      );
    default:
      return (
        <div className="flex flex-col gap-1.5" data-slot="stacked-filter">
          <Label className="text-sm font-medium" htmlFor={id}>
            {title}
          </Label>
          <Input
            id={id}
            inputMode={variant === "number" ? "numeric" : undefined}
            onChange={(event) => onChange(event.target.value)}
            placeholder={meta?.placeholder ?? title}
            type={variant === "number" ? "number" : "text"}
            value={typeof value === "string" ? value : ""}
          />
        </div>
      );
  }
}

type FilterSheetBodyProps<TData extends RowData> = {
  onOpenChange: (open: boolean) => void;
  propKey?: string;
  routeUrl?: string;
  table: AppTable<TData>;
};

/**
 * Mounted only while the sheet is open, so the draft is seeded from the table
 * on every open and thrown away on every close.
 */
function FilterSheetBody<TData extends RowData>({
  onOpenChange,
  propKey,
  routeUrl,
  table,
}: FilterSheetBodyProps<TData>) {
  const columns = useMemo(
    () => table.getAllColumns().filter((column) => column.getCanFilter()),
    [table]
  );
  const [draft, setDraft] = useState<FilterDraft>(() => ({
    filters: table.state.columnFilters.filter((filter) =>
      isActiveFilterValue(filter.value)
    ),
    search: String(table.state.globalFilter ?? ""),
  }));

  const dirty =
    signature(draft.filters) !== signature(table.state.columnFilters);
  const { count, loading } = useFilterPreviewCount({
    draft,
    enabled: dirty && Boolean(propKey),
    propKey: propKey ?? "",
    routeUrl,
  });

  const setValue = (id: string, value: unknown) =>
    setDraft((current) => ({
      ...current,
      filters: [
        ...current.filters.filter((filter) => filter.id !== id),
        ...(isActiveFilterValue(value) ? [{ id, value }] : []),
      ],
    }));

  const apply = () => {
    if (dirty) {
      table.setColumnFilters(draft.filters);
    }
    onOpenChange(false);
  };

  return (
    <>
      <SheetHeader className="pe-14">
        <SheetTitle>Filters</SheetTitle>
      </SheetHeader>
      <div className="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-4 pb-2">
        {columns.map((column) => (
          <StackedFilter
            column={column}
            key={column.id}
            onChange={(value) => setValue(column.id, value)}
            value={
              draft.filters.find((filter) => filter.id === column.id)?.value
            }
          />
        ))}
      </div>
      <SheetFooter className="mt-0 flex-row gap-2 border-t">
        <Button
          disabled={draft.filters.length === 0}
          onClick={() => setDraft((current) => ({ ...current, filters: [] }))}
          variant="outline"
        >
          Reset
        </Button>
        <Button aria-busy={loading} className="flex-1" onClick={apply}>
          {resultsLabel(count, dirty)}
        </Button>
        <p aria-live="polite" className="sr-only" role="status">
          {dirty && count !== null ? `${count} results` : ""}
        </p>
      </SheetFooter>
    </>
  );
}

export function DataTableFilterSheet<TData extends RowData>({
  open,
  onOpenChange,
  propKey,
  routeUrl,
  table,
}: {
  onOpenChange: (open: boolean) => void;
  open: boolean;
  propKey?: string;
  routeUrl?: string;
  table: AppTable<TData>;
}) {
  return (
    <Sheet onOpenChange={onOpenChange} open={open}>
      <SheetContent
        className="max-h-[85dvh] pb-[env(safe-area-inset-bottom)]"
        side="bottom"
      >
        <FilterSheetBody
          onOpenChange={onOpenChange}
          propKey={propKey}
          routeUrl={routeUrl}
          table={table}
        />
      </SheetContent>
    </Sheet>
  );
}
