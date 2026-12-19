import {
  SortableContext,
  useSortable,
  verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { FlexRender, type RowData } from "@tanstack/react-table";
import { cn } from "cn";
import { GripVertical } from "lucide-react";
import * as React from "react";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { useTableDensity } from "@/hooks/use-table-density";
import type {
  AppColumn,
  AppRow,
  AppTable,
  AppTableState,
} from "@/lib/table-features";

const DATA_FIELD_LIMIT = 3;
const NON_DATA_COLUMNS = new Set(["select", "actions"]);

export type MobileRoles<TData extends RowData> = {
  fields: AppColumn<TData>[];
  subtitle?: AppColumn<TData>;
  title?: AppColumn<TData>;
};

/**
 * Splits the data columns into a card's title, subtitle and fields. Columns opt
 * in through `meta.mobile`; with none declared, the first column is the title
 * and the next three are fields. `fieldIds` (the user's own pick) replaces the
 * field list, in column order; the title and subtitle never repeat as fields.
 */
export function resolveMobileRoles<TData extends RowData>(
  columns: AppColumn<TData>[],
  fieldIds?: string[] | null
): MobileRoles<TData> {
  const data = columns.filter((column) => !NON_DATA_COLUMNS.has(column.id));
  const roleOf = (column: AppColumn<TData>) => column.columnDef.meta?.mobile;
  const hasRoles = data.some(roleOf);

  const title = hasRoles
    ? (data.find((column) => roleOf(column) === "title") ??
      data.find((column) => roleOf(column) === undefined))
    : data[0];
  const subtitle = hasRoles
    ? data.find((column) => roleOf(column) === "subtitle")
    : undefined;

  if (fieldIds) {
    const chosen = new Set(fieldIds);

    return {
      fields: data.filter(
        (column) =>
          chosen.has(column.id) && column !== title && column !== subtitle
      ),
      subtitle,
      title,
    };
  }

  return {
    fields: hasRoles
      ? data.filter((column) => roleOf(column) === "field")
      : data.slice(1, 1 + DATA_FIELD_LIMIT),
    subtitle,
    title,
  };
}

/** The columns a user can tick as card lines: everything but title and subtitle. */
export function resolveCardFieldColumns<TData extends RowData>(
  columns: AppColumn<TData>[]
): AppColumn<TData>[] {
  const { title, subtitle } = resolveMobileRoles(columns);

  return columns.filter(
    (column) =>
      !NON_DATA_COLUMNS.has(column.id) &&
      column !== title &&
      column !== subtitle
  );
}

/** The row's title as plain text, for accessible names. */
export function rowTitleText<TData extends RowData>(
  row: AppRow<TData>
): string | undefined {
  const { title } = resolveMobileRoles(
    row.getAllCells().map((cell) => cell.column)
  );
  const value = title ? row.getValue(title.id) : undefined;

  return typeof value === "string" || typeof value === "number"
    ? String(value)
    : undefined;
}

/** True inside a phone card, where cells show their value and never an editor. */
export const CardLayoutContext = React.createContext(false);

const selectCardState = (state: AppTableState) => ({
  rowSelection: state.rowSelection,
});

type DataTableCardsProps<TData extends RowData> = {
  cardFields?: string[] | null;
  emptyState?: React.ReactNode;
  enableReorder?: boolean;
  getRowLabel?: (row: AppRow<TData>) => string;
  getRowProps?: (row: AppRow<TData>) => React.ComponentProps<"tr">;
  renderRowActions?: (row: AppRow<TData>) => React.ReactNode;
  table: AppTable<TData>;
};

type CardSortable = {
  handle: React.ReactNode;
  isDragging: boolean;
  setNodeRef: (node: HTMLElement | null) => void;
  style: React.CSSProperties;
};

function SortableCard<TData extends RowData>(
  props: Omit<React.ComponentProps<typeof DataTableCard<TData>>, "sortable">
) {
  const {
    attributes,
    isDragging,
    listeners,
    setNodeRef,
    transform,
    transition,
  } = useSortable({ id: props.row.id });

  return (
    <DataTableCard
      {...props}
      sortable={{
        handle: (
          <button
            aria-label="Drag to reorder"
            className="text-muted-foreground hover:text-foreground flex shrink-0 cursor-grab touch-none items-center justify-center active:cursor-grabbing"
            data-touch-target
            type="button"
            {...attributes}
            {...listeners}
          >
            <GripVertical className="size-4" />
          </button>
        ),
        isDragging,
        setNodeRef,
        style: { transform: CSS.Transform.toString(transform), transition },
      }}
    />
  );
}

function DataTableCard<TData extends RowData>({
  cardFields,
  getRowLabel,
  getRowProps,
  renderRowActions,
  row,
  sortable,
}: {
  cardFields?: string[] | null;
  sortable?: CardSortable;
  getRowLabel?: (row: AppRow<TData>) => string;
  getRowProps?: (row: AppRow<TData>) => React.ComponentProps<"tr">;
  renderRowActions?: (row: AppRow<TData>) => React.ReactNode;
  row: AppRow<TData>;
}) {
  const rowLabel = getRowLabel?.(row) ?? rowTitleText(row) ?? "row";
  // Every cell, not the visible ones: a card's lines are chosen separately
  // from the desktop table's visible columns.
  const cells = row.getAllCells();
  const roles = resolveMobileRoles(
    cells.map((cell) => cell.column),
    cardFields
  );
  const cellOf = (column?: AppColumn<TData>) =>
    column ? cells.find((cell) => cell.column.id === column.id) : undefined;

  const titleCell = cellOf(roles.title);
  const subtitleCell = cellOf(roles.subtitle);
  const hasSelect = cells.some((cell) => cell.column.id === "select");
  const rowProps = getRowProps?.(row) as
    | React.ComponentProps<"article">
    | undefined;

  return (
    <CardLayoutContext.Provider value>
      <li
        className={cn(sortable?.isDragging && "relative z-10")}
        ref={sortable?.setNodeRef}
        style={sortable?.style}
      >
        <article
          {...rowProps}
          aria-label={rowLabel}
          className={cn(
            "bg-background data-[state=selected]:bg-muted flex items-start gap-3 rounded-md border p-3 group-data-[density=compact]/cards:p-2",
            rowProps?.className
          )}
          data-state={row.getIsSelected() ? "selected" : undefined}
        >
          {sortable?.handle}
          {hasSelect ? (
            <label className="flex items-center justify-start pointer-coarse:p-3.5">
              <Checkbox
                aria-label={`Select ${rowLabel}`}
                checked={row.getIsSelected()}
                onCheckedChange={(value) => row.toggleSelected(!!value)}
              />
            </label>
          ) : null}
          <div className="min-w-0 flex-1">
            <h3 className="truncate font-medium">
              {titleCell ? <FlexRender cell={titleCell} /> : null}
            </h3>
            {subtitleCell ? (
              <div className="text-muted-foreground truncate text-sm">
                <FlexRender cell={subtitleCell} />
              </div>
            ) : null}
            {roles.fields.length > 0 ? (
              <dl className="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 text-sm group-data-[density=compact]/cards:mt-1 group-data-[density=compact]/cards:gap-y-1">
                {roles.fields.map((column) => {
                  const cell = cellOf(column);

                  return cell ? (
                    <div className="min-w-0" key={column.id}>
                      <dt className="text-muted-foreground text-xs">
                        {column.columnDef.meta?.label ?? column.id}
                      </dt>
                      <dd className="truncate">
                        <FlexRender cell={cell} />
                      </dd>
                    </div>
                  ) : null;
                })}
              </dl>
            ) : null}
          </div>
          {renderRowActions ? (
            <div className="shrink-0">{renderRowActions(row)}</div>
          ) : null}
        </article>
      </li>
    </CardLayoutContext.Provider>
  );
}

export function DataTableCards<TData extends RowData>({
  cardFields,
  emptyState,
  enableReorder = false,
  getRowLabel,
  getRowProps,
  renderRowActions,
  table,
}: DataTableCardsProps<TData>) {
  const { density } = useTableDensity();

  return (
    <table.Subscribe selector={selectCardState}>
      {() => {
        const rows = table.getRowModel().rows;

        if (rows.length === 0) {
          return (
            <div className="rounded-md border">
              {emptyState ?? (
                <p className="p-6 text-center text-sm">No results.</p>
              )}
            </div>
          );
        }

        const Card = enableReorder ? SortableCard : DataTableCard;
        const list = (
          <ul
            className="group/cards flex flex-col gap-2 data-[density=compact]:gap-1"
            data-density={density === "compact" ? "compact" : undefined}
          >
            {rows.map((row) => (
              <Card
                cardFields={cardFields}
                getRowLabel={getRowLabel}
                getRowProps={getRowProps}
                key={row.id}
                renderRowActions={renderRowActions}
                row={row}
              />
            ))}
          </ul>
        );

        return enableReorder ? (
          <SortableContext
            items={rows.map((row) => row.id)}
            strategy={verticalListSortingStrategy}
          >
            {list}
          </SortableContext>
        ) : (
          list
        );
      }}
    </table.Subscribe>
  );
}
