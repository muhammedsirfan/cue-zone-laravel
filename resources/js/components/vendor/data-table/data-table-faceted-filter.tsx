"use client";

import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import { Check, PlusCircle, XCircle } from "lucide-react";
import * as React from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  CommandSeparator,
} from "@/components/shadcn/ui/command";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { Separator } from "@/components/shadcn/ui/separator";
import type { AppColumn } from "@/lib/table-features";
import type { Option } from "@/types/data-table";

type DataTableFacetedFilterProps<TData extends RowData, TValue> = {
  column?: AppColumn<TData, TValue>;
  /** `stacked` lists the options inline, for a sheet that holds a draft. */
  layout?: "popover" | "stacked";
  multiple?: boolean;
  /** With `onChange`, the filter reads `value` and writes to the callback instead of the column. */
  onChange?: (value: string[] | undefined) => void;
  options: Option[];
  title?: string;
  value?: unknown;
};

export function DataTableFacetedFilter<TData extends RowData, TValue>({
  column,
  title,
  options,
  multiple,
  layout = "popover",
  onChange,
  value,
}: DataTableFacetedFilterProps<TData, TValue>) {
  const [open, setOpen] = React.useState(false);

  const columnFilterValue = onChange ? value : column?.getFilterValue();
  const setFilterValue = React.useCallback(
    (next: string[] | undefined) => {
      if (onChange) {
        onChange(next);
      } else {
        column?.setFilterValue(next);
      }
    },
    [column, onChange]
  );
  const selectedValues = React.useMemo(
    () => new Set(Array.isArray(columnFilterValue) ? columnFilterValue : []),
    [columnFilterValue]
  );

  const onItemSelect = React.useCallback(
    (option: Option, isSelected: boolean) => {
      if (!(column || onChange)) {
        return;
      }

      if (multiple) {
        const newSelectedValues = new Set(selectedValues);
        if (isSelected) {
          newSelectedValues.delete(option.value);
        } else {
          newSelectedValues.add(option.value);
        }
        const filterValues = Array.from(newSelectedValues);
        setFilterValue(filterValues.length ? filterValues : undefined);
      } else {
        setFilterValue(isSelected ? undefined : [option.value]);
        setOpen(false);
      }
    },
    [column, multiple, onChange, selectedValues, setFilterValue]
  );

  const onReset = React.useCallback(
    (event?: React.MouseEvent) => {
      event?.stopPropagation();
      setFilterValue(undefined);
    },
    [setFilterValue]
  );

  if (layout === "stacked") {
    return (
      <fieldset
        className="flex min-w-0 flex-col gap-1"
        data-slot="stacked-filter"
      >
        <legend className="mb-1 text-sm font-medium">{title}</legend>
        {options.map((option) => {
          const isSelected = selectedValues.has(option.value);

          return (
            <label
              className="flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-1"
              key={option.value}
            >
              <Checkbox
                aria-label={option.label}
                checked={isSelected}
                onCheckedChange={() => onItemSelect(option, isSelected)}
              />
              {option.icon && <option.icon className="size-4" />}
              <span className="truncate">{option.label}</span>
              {option.count === undefined ? null : (
                <span className="text-muted-foreground ms-auto font-mono text-xs">
                  {option.count}
                </span>
              )}
            </label>
          );
        })}
      </fieldset>
    );
  }

  return (
    <Popover onOpenChange={setOpen} open={open}>
      <PopoverTrigger
        render={
          <Button className="border-dashed" size="sm" variant="outline" />
        }
      >
        {selectedValues?.size > 0 ? (
          <div
            aria-label={`Clear ${title} filter`}
            className="focus-visible:ring-ring rounded-sm opacity-70 transition-opacity hover:opacity-100 focus-visible:ring-1 focus-visible:outline-none"
            onClick={onReset}
            role="button"
            tabIndex={0}
          >
            <XCircle className="size-4" />
          </div>
        ) : (
          <PlusCircle className="size-4" />
        )}
        {title}
        {selectedValues?.size > 0 && (
          <>
            <Separator
              className="mx-0.5 data-[orientation=vertical]:h-4"
              orientation="vertical"
            />
            <Badge
              className="rounded-sm px-1 font-normal lg:hidden"
              variant="secondary"
            >
              {selectedValues.size}
            </Badge>
            <div className="hidden items-center gap-1 lg:flex">
              {selectedValues.size > 2 ? (
                <Badge
                  className="rounded-sm px-1 font-normal"
                  variant="secondary"
                >
                  {selectedValues.size} selected
                </Badge>
              ) : (
                options
                  .filter((option) => selectedValues.has(option.value))
                  .map((option) => (
                    <Badge
                      className="rounded-sm px-1 font-normal"
                      key={option.value}
                      variant="secondary"
                    >
                      {option.label}
                    </Badge>
                  ))
              )}
            </div>
          </>
        )}
      </PopoverTrigger>
      <PopoverContent align="start" className="w-50 p-0">
        <Command>
          <CommandInput placeholder={title} />
          <CommandList className="max-h-full">
            <CommandEmpty>No results found.</CommandEmpty>
            <CommandGroup className="max-h-75 overflow-x-hidden overflow-y-auto">
              {options.map((option) => {
                const isSelected = selectedValues.has(option.value);

                return (
                  <CommandItem
                    key={option.value}
                    onSelect={() => onItemSelect(option, isSelected)}
                  >
                    <div
                      className={cn(
                        "border-primary flex size-4 items-center justify-center rounded-sm border",
                        isSelected
                          ? "bg-primary"
                          : "opacity-50 [&_svg]:invisible"
                      )}
                    >
                      <Check />
                    </div>
                    {option.icon && <option.icon className="size-4" />}
                    <span className="truncate">{option.label}</span>
                    {option.count === undefined ? null : (
                      <span className="ms-auto font-mono text-xs">
                        {option.count}
                      </span>
                    )}
                  </CommandItem>
                );
              })}
            </CommandGroup>
            {selectedValues.size > 0 && (
              <>
                <CommandSeparator />
                <CommandGroup>
                  <CommandItem
                    className="justify-center text-center"
                    onSelect={() => onReset()}
                  >
                    Clear filters
                  </CommandItem>
                </CommandGroup>
              </>
            )}
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
