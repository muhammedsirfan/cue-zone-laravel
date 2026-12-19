"use client";

import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import { PlusCircle, XCircle } from "lucide-react";
import * as React from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Input } from "@/components/shadcn/ui/input";
import { Label } from "@/components/shadcn/ui/label";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { Separator } from "@/components/shadcn/ui/separator";
import { Slider } from "@/components/shadcn/ui/slider";
import type { AppColumn } from "@/lib/table-features";

/** Fallback bounds when a column ships no `meta.range`. */
const DEFAULT_MIN = 0;
const DEFAULT_MAX = 100;

type Range = {
  max: number;
  min: number;
};

type RangeValue = [number, number];

function getIsValidRange(value: unknown): value is RangeValue {
  return (
    Array.isArray(value) &&
    value.length === 2 &&
    typeof value[0] === "number" &&
    typeof value[1] === "number"
  );
}

type DataTableSliderFilterProps<TData extends RowData> = {
  column: AppColumn<TData>;
  /** `stacked` renders the controls inline, for a sheet that holds a draft. */
  layout?: "popover" | "stacked";
  /** With `onChange`, the filter reads `value` and writes to the callback instead of the column. */
  onChange?: (value: RangeValue | undefined) => void;
  title?: string;
  value?: unknown;
};

export function DataTableSliderFilter<TData extends RowData>({
  column,
  title,
  layout = "popover",
  onChange,
  value,
}: DataTableSliderFilterProps<TData>) {
  const id = React.useId();

  const currentValue = onChange ? value : column.getFilterValue();
  const columnFilterValue = getIsValidRange(currentValue)
    ? currentValue
    : undefined;
  const setFilterValue = React.useCallback(
    (next: RangeValue | undefined) => {
      if (onChange) {
        onChange(next);
      } else {
        column.setFilterValue(next);
      }
    },
    [column, onChange]
  );

  const defaultRange = column.columnDef.meta?.range;
  const unit = column.columnDef.meta?.unit;

  // Bounds come from the column's `meta.range` (server-supplied), never from
  // faceting: every table here is server-paginated, so a client-side facet would
  // only ever describe the rows on the current page.
  const { min, max, step } = React.useMemo<Range & { step: number }>(() => {
    let minValue = DEFAULT_MIN;
    let maxValue = DEFAULT_MAX;

    if (defaultRange && getIsValidRange(defaultRange)) {
      [minValue, maxValue] = defaultRange;
    }

    const rangeSize = maxValue - minValue;
    const step =
      rangeSize <= 20
        ? 1
        : rangeSize <= 100
          ? Math.ceil(rangeSize / 20)
          : Math.ceil(rangeSize / 50);

    return { max: maxValue, min: minValue, step };
  }, [defaultRange]);

  const range = React.useMemo(
    (): RangeValue => columnFilterValue ?? [min, max],
    [columnFilterValue, min, max]
  );

  const formatValue = React.useCallback(
    (value: number) =>
      value.toLocaleString(undefined, { maximumFractionDigits: 0 }),
    []
  );

  const onFromInputChange = React.useCallback(
    (event: React.ChangeEvent<HTMLInputElement>) => {
      const numValue = Number(event.target.value);
      if (!Number.isNaN(numValue) && numValue >= min && numValue <= range[1]) {
        setFilterValue([numValue, range[1]]);
      }
    },
    [min, range, setFilterValue]
  );

  const onToInputChange = React.useCallback(
    (event: React.ChangeEvent<HTMLInputElement>) => {
      const numValue = Number(event.target.value);
      if (!Number.isNaN(numValue) && numValue <= max && numValue >= range[0]) {
        setFilterValue([range[0], numValue]);
      }
    },
    [max, range, setFilterValue]
  );

  const onSliderValueChange = React.useCallback(
    (thumbs: number | readonly number[]) => {
      if (Array.isArray(thumbs) && thumbs.length === 2) {
        setFilterValue([thumbs[0], thumbs[1]] as RangeValue);
      }
    },
    [setFilterValue]
  );

  const onReset = React.useCallback(
    (event: React.MouseEvent) => {
      if (event.target instanceof HTMLDivElement) {
        event.stopPropagation();
      }
      setFilterValue(undefined);
    },
    [setFilterValue]
  );

  if (layout === "stacked") {
    return (
      <fieldset
        className="flex min-w-0 flex-col gap-3"
        data-slot="stacked-filter"
      >
        <legend className="mb-1 text-sm font-medium" id={`${id}-title`}>
          {title}
          {unit ? ` (${unit})` : ""}
        </legend>
        <div className="flex items-center gap-3">
          <Label className="sr-only" htmlFor={`${id}-from`}>
            {title} from
          </Label>
          <Input
            className="min-w-0 flex-1"
            id={`${id}-from`}
            inputMode="numeric"
            max={max}
            min={min}
            onChange={onFromInputChange}
            placeholder={min.toString()}
            type="number"
            value={range[0]?.toString()}
          />
          <Label className="sr-only" htmlFor={`${id}-to`}>
            {title} to
          </Label>
          <Input
            className="min-w-0 flex-1"
            id={`${id}-to`}
            inputMode="numeric"
            max={max}
            min={min}
            onChange={onToInputChange}
            placeholder={max.toString()}
            type="number"
            value={range[1]?.toString()}
          />
        </div>
        <Label className="sr-only" htmlFor={`${id}-slider`}>
          {title} slider
        </Label>
        <Slider
          aria-labelledby={`${id}-title`}
          id={`${id}-slider`}
          max={max}
          min={min}
          onValueChange={onSliderValueChange}
          step={step}
          value={range}
        />
        {columnFilterValue && (
          <Button
            aria-label={`Clear ${title} filter`}
            onClick={onReset}
            variant="outline"
          >
            Clear
          </Button>
        )}
      </fieldset>
    );
  }

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button className="border-dashed" size="sm" variant="outline" />
        }
      >
        {columnFilterValue ? (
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
          <PlusCircle />
        )}
        <span>{title}</span>
        {columnFilterValue ? (
          <>
            <Separator
              className="mx-0.5 data-[orientation=vertical]:h-4"
              orientation="vertical"
            />
            {formatValue(columnFilterValue[0])} -{" "}
            {formatValue(columnFilterValue[1])}
            {unit ? ` ${unit}` : ""}
          </>
        ) : null}
      </PopoverTrigger>
      <PopoverContent align="start" className="flex w-auto flex-col gap-4">
        <div className="flex flex-col gap-3">
          <p className="leading-none font-medium peer-disabled:cursor-not-allowed peer-disabled:opacity-70">
            {title}
          </p>
          <div className="flex items-center gap-4">
            <Label className="sr-only" htmlFor={`${id}-from`}>
              From
            </Label>
            <div className="relative">
              <Input
                aria-valuemax={max}
                aria-valuemin={min}
                className={cn("h-8 w-24", unit && "pe-8")}
                id={`${id}-from`}
                inputMode="numeric"
                max={max}
                min={min}
                onChange={onFromInputChange}
                pattern="[0-9]*"
                placeholder={min.toString()}
                type="number"
                value={range[0]?.toString()}
              />
              {unit && (
                <span className="bg-accent text-muted-foreground absolute end-0 top-0 bottom-0 flex items-center rounded-e-md px-2 text-sm">
                  {unit}
                </span>
              )}
            </div>
            <Label className="sr-only" htmlFor={`${id}-to`}>
              to
            </Label>
            <div className="relative">
              <Input
                aria-valuemax={max}
                aria-valuemin={min}
                className={cn("h-8 w-24", unit && "pe-8")}
                id={`${id}-to`}
                inputMode="numeric"
                max={max}
                min={min}
                onChange={onToInputChange}
                pattern="[0-9]*"
                placeholder={max.toString()}
                type="number"
                value={range[1]?.toString()}
              />
              {unit && (
                <span className="bg-accent text-muted-foreground absolute end-0 top-0 bottom-0 flex items-center rounded-e-md px-2 text-sm">
                  {unit}
                </span>
              )}
            </div>
          </div>
          <Label className="sr-only" htmlFor={`${id}-slider`}>
            {title} slider
          </Label>
          <Slider
            id={`${id}-slider`}
            max={max}
            min={min}
            onValueChange={onSliderValueChange}
            step={step}
            value={range}
          />
        </div>
        <Button
          aria-label={`Clear ${title} filter`}
          onClick={onReset}
          size="sm"
          variant="outline"
        >
          Clear
        </Button>
      </PopoverContent>
    </Popover>
  );
}
