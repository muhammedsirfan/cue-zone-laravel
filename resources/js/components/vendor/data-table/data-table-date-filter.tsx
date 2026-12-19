"use client";

import type { RowData } from "@tanstack/react-table";
import { CalendarIcon, XCircle } from "lucide-react";
import * as React from "react";
import type { DateRange } from "react-day-picker";

import { Button } from "@/components/shadcn/ui/button";
import { Calendar } from "@/components/shadcn/ui/calendar";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { Separator } from "@/components/shadcn/ui/separator";
import { formatDate } from "@/lib/datetime";
import type { AppColumn } from "@/lib/table-features";

type DateSelection = Date[] | DateRange;

const ISO_DATE_REGEX = /^\d{4}-\d{2}-\d{2}$/u;

function getIsDateRange(value: DateSelection): value is DateRange {
  return value && typeof value === "object" && !Array.isArray(value);
}

/** Serialize a date to a timezone-stable `Y-m-d` token for the URL/server. */
function toISODate(date: Date): string {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

function parseAsDate(value: number | string | undefined): Date | undefined {
  if (!value) {
    return;
  }
  // `Y-m-d` tokens are parsed as local dates to avoid an off-by-one day shift.
  if (typeof value === "string" && ISO_DATE_REGEX.test(value)) {
    const [year, month, day] = value.split("-").map(Number);
    const date = new Date(year, month - 1, day);
    return Number.isNaN(date.getTime()) ? undefined : date;
  }
  const numeric = typeof value === "string" ? Number(value) : value;
  const date = new Date(numeric);
  return Number.isNaN(date.getTime()) ? undefined : date;
}

function parseColumnFilterValue(value: unknown) {
  if (value === null || value === undefined) {
    return [];
  }

  if (Array.isArray(value)) {
    return value.map((item) => {
      if (typeof item === "number" || typeof item === "string") {
        return item;
      }
    });
  }

  if (typeof value === "string" || typeof value === "number") {
    return [value];
  }

  return [];
}

type DataTableDateFilterProps<TData extends RowData> = {
  column: AppColumn<TData>;
  /** `stacked` shows a full-width row that unfolds the calendar inline, for a sheet that holds a draft. */
  layout?: "popover" | "stacked";
  multiple?: boolean;
  /** With `onChange`, the filter reads `value` and writes to the callback instead of the column. */
  onChange?: (value: unknown) => void;
  title?: string;
  value?: unknown;
};

export function DataTableDateFilter<TData extends RowData>({
  column,
  title,
  multiple,
  layout = "popover",
  onChange,
  value,
}: DataTableDateFilterProps<TData>) {
  const [expanded, setExpanded] = React.useState(false);
  const columnFilterValue = onChange ? value : column.getFilterValue();
  const setFilterValue = React.useCallback(
    (next: unknown) => {
      if (onChange) {
        onChange(next);
      } else {
        column.setFilterValue(next);
      }
    },
    [column, onChange]
  );

  const selectedDates = React.useMemo<DateSelection>(() => {
    if (!columnFilterValue) {
      return multiple ? { from: undefined, to: undefined } : [];
    }

    if (multiple) {
      const timestamps = parseColumnFilterValue(columnFilterValue);
      return {
        from: parseAsDate(timestamps[0]),
        to: parseAsDate(timestamps[1]),
      };
    }

    const timestamps = parseColumnFilterValue(columnFilterValue);
    const date = parseAsDate(timestamps[0]);
    return date ? [date] : [];
  }, [columnFilterValue, multiple]);

  const onSelect = React.useCallback(
    (date: Date | DateRange | undefined) => {
      if (!date) {
        setFilterValue(undefined);
        return;
      }

      if (multiple && !("getTime" in date)) {
        const from = date.from ? toISODate(date.from) : undefined;
        const to = date.to ? toISODate(date.to) : undefined;
        setFilterValue(from || to ? [from, to] : undefined);
      } else if (!multiple && "getTime" in date) {
        setFilterValue(toISODate(date));
      }
    },
    [multiple, setFilterValue]
  );

  const onReset = React.useCallback(
    (event: React.MouseEvent) => {
      event.stopPropagation();
      setFilterValue(undefined);
    },
    [setFilterValue]
  );

  const hasValue = React.useMemo(() => {
    if (multiple) {
      if (!getIsDateRange(selectedDates)) {
        return false;
      }
      return selectedDates.from || selectedDates.to;
    }
    if (!Array.isArray(selectedDates)) {
      return false;
    }
    return selectedDates.length > 0;
  }, [multiple, selectedDates]);

  const formatDateRange = React.useCallback((range: DateRange) => {
    if (!(range.from || range.to)) {
      return "";
    }
    if (range.from && range.to) {
      return `${formatDate(range.from)} - ${formatDate(range.to)}`;
    }
    return formatDate(range.from ?? range.to);
  }, []);

  const label = React.useMemo(() => {
    if (multiple) {
      if (!getIsDateRange(selectedDates)) {
        return null;
      }

      const hasSelectedDates = selectedDates.from || selectedDates.to;
      const dateText = hasSelectedDates
        ? formatDateRange(selectedDates)
        : "Select date range";

      return (
        <span className="flex items-center gap-2">
          <span>{title}</span>
          {hasSelectedDates && (
            <>
              <Separator
                className="mx-0.5 data-[orientation=vertical]:h-4"
                orientation="vertical"
              />
              <span>{dateText}</span>
            </>
          )}
        </span>
      );
    }

    if (getIsDateRange(selectedDates)) {
      return null;
    }

    const hasSelectedDate = selectedDates.length > 0;
    const dateText = hasSelectedDate
      ? formatDate(selectedDates[0])
      : "Select date";

    return (
      <span className="flex items-center gap-2">
        <span>{title}</span>
        {hasSelectedDate && (
          <>
            <Separator
              className="mx-0.5 data-[orientation=vertical]:h-4"
              orientation="vertical"
            />
            <span>{dateText}</span>
          </>
        )}
      </span>
    );
  }, [selectedDates, multiple, formatDateRange, title]);

  const calendar = multiple ? (
    <Calendar
      captionLayout="dropdown"
      mode="range"
      onSelect={onSelect}
      selected={
        getIsDateRange(selectedDates)
          ? selectedDates
          : { from: undefined, to: undefined }
      }
    />
  ) : (
    <Calendar
      captionLayout="dropdown"
      mode="single"
      onSelect={onSelect}
      selected={getIsDateRange(selectedDates) ? undefined : selectedDates[0]}
    />
  );

  if (layout === "stacked") {
    return (
      <div className="flex min-w-0 flex-col gap-2" data-slot="stacked-filter">
        <div className="flex gap-2">
          <Button
            aria-expanded={expanded}
            className="min-w-0 flex-1 justify-start"
            onClick={() => setExpanded((open) => !open)}
            variant="outline"
          >
            <CalendarIcon />
            {label}
          </Button>
          {hasValue && (
            <Button
              aria-label={`Clear ${title} filter`}
              onClick={() => setFilterValue(undefined)}
              size="icon"
              variant="outline"
            >
              <XCircle />
            </Button>
          )}
        </div>
        {expanded && <div className="flex justify-center">{calendar}</div>}
      </div>
    );
  }

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button className="border-dashed" size="sm" variant="outline" />
        }
      >
        {hasValue ? (
          <div
            aria-label={`Clear ${title} filter`}
            className="focus-visible:ring-ring rounded-sm opacity-70 transition-opacity hover:opacity-100 focus-visible:ring-1 focus-visible:outline-none"
            onClick={onReset}
            role="button"
            tabIndex={0}
          >
            <XCircle />
          </div>
        ) : (
          <CalendarIcon />
        )}
        {label}
      </PopoverTrigger>
      <PopoverContent align="start" className="w-auto p-0">
        {calendar}
      </PopoverContent>
    </Popover>
  );
}
