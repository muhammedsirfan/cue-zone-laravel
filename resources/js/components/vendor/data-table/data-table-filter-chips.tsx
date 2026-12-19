"use client";

import type { RowData } from "@tanstack/react-table";
import { X } from "lucide-react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { isActiveFilterValue, resetTableFilters } from "@/lib/data-table";
import { formatDate } from "@/lib/datetime";
import type { AppColumn, AppTable } from "@/lib/table-features";

const MAX_NAMED_VALUES = 2;

function asList(value: unknown): unknown[] {
  return Array.isArray(value) ? value : [value];
}

function isBlank(value: unknown): boolean {
  return value === undefined || value === null || value === "";
}

function formatRange(value: unknown[], unit?: string): string {
  const [min, max] = value;
  const suffix = unit ? ` ${unit}` : "";

  if (isBlank(min)) {
    return `Up to ${max}${suffix}`;
  }
  if (isBlank(max)) {
    return `From ${min}${suffix}`;
  }
  return `${min}–${max}${suffix}`;
}

function formatDates(value: unknown[]): string {
  const [from, to] = value.map((item) =>
    isBlank(item) ? undefined : formatDate(item as string)
  );

  if (from && to) {
    return `${from} – ${to}`;
  }
  if (value.length < 2) {
    return from ?? "";
  }
  return from ? `From ${from}` : `Until ${to}`;
}

/** The value half of a chip: "Active, Inactive +1", "10–50 USD", "07 Sep 2026". */
export function formatFilterChip<TData extends RowData>(
  column: AppColumn<TData>,
  value: unknown
): string {
  const { options, unit, variant } = column.columnDef.meta ?? {};
  const list = asList(value);

  switch (variant) {
    case "select":
    case "multiSelect": {
      const labels = list.map(
        (item) =>
          options?.find((option) => option.value === String(item))?.label ??
          String(item)
      );
      const rest = labels.length - MAX_NAMED_VALUES;

      return rest > 0
        ? `${labels.slice(0, MAX_NAMED_VALUES).join(", ")} +${rest}`
        : labels.join(", ");
    }
    case "range":
      return formatRange(list, unit);
    case "date":
    case "dateRange":
      return formatDates(list);
    default:
      return String(value);
  }
}

type Chip = { label: string; onRemove: () => void };

export function DataTableFilterChips<TData extends RowData>({
  table,
}: {
  table: AppTable<TData>;
}) {
  const globalFilter = String(table.state.globalFilter ?? "");

  const chips: Chip[] = [];

  for (const filter of table.state.columnFilters) {
    const column = table.getColumn(filter.id);

    if (column && isActiveFilterValue(filter.value)) {
      chips.push({
        label: `${column.columnDef.meta?.label ?? column.id}: ${formatFilterChip(column, filter.value)}`,
        onRemove: () => column.setFilterValue(undefined),
      });
    }
  }

  if (globalFilter.trim() !== "") {
    chips.push({
      label: `Search: ${globalFilter.trim()}`,
      onRemove: () => table.setGlobalFilter(""),
    });
  }

  if (chips.length === 0) {
    return null;
  }

  return (
    <div
      aria-label="Active filters"
      className="no-scrollbar -my-2.5 flex items-center gap-2 py-2.5 max-md:overflow-x-auto md:flex-wrap"
      data-density="compact"
      data-slot="data-table-filter-chips"
      role="group"
    >
      {chips.map((chip) => (
        <Badge
          className="h-6 shrink-0 overflow-visible ps-2 pe-1"
          key={chip.label}
          variant="secondary"
        >
          {chip.label}
          <Button
            aria-label={`Remove filter ${chip.label}`}
            className="size-4"
            onClick={chip.onRemove}
            size="icon-xs"
            variant="ghost"
          >
            <X />
          </Button>
        </Badge>
      ))}
      {chips.length > 1 && (
        <Button
          className="shrink-0"
          onClick={() => resetTableFilters(table)}
          size="xs"
          variant="ghost"
        >
          Clear all
        </Button>
      )}
    </div>
  );
}
