"use client";

import type { RowData } from "@tanstack/react-table";
import { cn } from "cn";
import { Check, ChevronsUpDown, Settings2 } from "lucide-react";
import { useMemo } from "react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from "@/components/shadcn/ui/command";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import {
  ToggleGroup,
  ToggleGroupItem,
} from "@/components/shadcn/ui/toggle-group";
import {
  resolveCardFieldColumns,
  resolveMobileRoles,
} from "@/components/vendor/data-table/data-table-cards";
import { useIsMobile } from "@/hooks/use-mobile";
import { type TableDensity, useTableDensity } from "@/hooks/use-table-density";
import type { AppTable } from "@/lib/table-features";

type DataTableViewOptionsProps<TData extends RowData> = {
  /** The user's card lines, or `null` for the columns' `meta.mobile` roles. */
  cardFields?: string[] | null;
  /** On the card layout the list picks card lines instead of columns. */
  layout?: "table" | "cards";
  onCardFieldsChange?: (fields: string[]) => void;
  table: AppTable<TData>;
};

export function DataTableViewOptions<TData extends RowData>({
  cardFields,
  layout = "table",
  onCardFieldsChange,
  table,
}: DataTableViewOptionsProps<TData>) {
  const isPhone = useIsMobile(768);
  const { density, setDensity } = useTableDensity();

  const cardMode = layout === "cards";

  const columns = useMemo(
    () =>
      cardMode
        ? resolveCardFieldColumns(table.getAllLeafColumns())
        : table
            .getAllColumns()
            .filter(
              (column) =>
                typeof column.accessorFn !== "undefined" && column.getCanHide()
            ),
    [cardMode, table]
  );

  const cardFieldIds = useMemo(() => {
    const known = new Set(columns.map((column) => column.id));
    const current =
      cardFields ??
      resolveMobileRoles(table.getAllLeafColumns()).fields.map(
        (column) => column.id
      );

    return new Set(current.filter((id) => known.has(id)));
  }, [cardFields, columns, table]);

  const toggleCardField = (id: string) => {
    const next = new Set(cardFieldIds);
    if (!next.delete(id)) {
      next.add(id);
    }

    onCardFieldsChange?.(
      columns.filter((column) => next.has(column.id)).map((column) => column.id)
    );
  };

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button
            aria-label={cardMode ? "Toggle card fields" : "Toggle columns"}
            className="h-8"
            role="combobox"
            size={isPhone ? "icon" : "sm"}
            variant="outline"
          />
        }
      >
        <Settings2 className="size-4" />
        {!isPhone && (
          <>
            View
            <ChevronsUpDown className="ms-auto size-4 opacity-50" />
          </>
        )}
      </PopoverTrigger>
      <PopoverContent align="end" className="w-56 p-0">
        <div className="flex flex-col gap-1.5 border-b p-2">
          <span className="text-muted-foreground text-xs">Density</span>
          <ToggleGroup
            aria-label="Density"
            className="w-full"
            onValueChange={([next]) => {
              if (next) {
                setDensity(next as TableDensity);
              }
            }}
            size="sm"
            spacing={0}
            value={[density]}
            variant="outline"
          >
            <ToggleGroupItem
              className="flex-1"
              data-touch-target
              value="comfortable"
            >
              Comfortable
            </ToggleGroupItem>
            <ToggleGroupItem
              className="flex-1"
              data-touch-target
              value="compact"
            >
              Compact
            </ToggleGroupItem>
          </ToggleGroup>
        </div>
        <Command>
          <CommandInput
            placeholder={
              cardMode ? "Search card fields..." : "Search columns..."
            }
          />
          <CommandList>
            <CommandEmpty>No columns found.</CommandEmpty>
            <CommandGroup heading={cardMode ? "Card fields" : "Columns"}>
              {columns.map((column) => (
                <CommandItem
                  className="cursor-pointer"
                  key={column.id}
                  onSelect={() =>
                    cardMode
                      ? toggleCardField(column.id)
                      : column.toggleVisibility(!column.getIsVisible())
                  }
                  value={String(column.columnDef.meta?.label ?? column.id)}
                >
                  <Check
                    className={cn(
                      "size-4",
                      (
                        cardMode
                          ? cardFieldIds.has(column.id)
                          : column.getIsVisible()
                      )
                        ? "opacity-100"
                        : "opacity-0"
                    )}
                  />
                  <span className="flex-1 truncate">
                    {column.columnDef.meta?.label ?? column.id}
                  </span>
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}
