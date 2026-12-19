import {
  closestCenter,
  DndContext,
  type DragEndEvent,
  KeyboardSensor,
  PointerSensor,
  useSensor,
  useSensors,
} from "@dnd-kit/core";
import { restrictToVerticalAxis } from "@dnd-kit/modifiers";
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
import { useDirection } from "@/components/shadcn/ui/direction";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import { DataTableCards } from "@/components/vendor/data-table/data-table-cards";
import { DataTablePagination } from "@/components/vendor/data-table/data-table-pagination";
import { useTableDensity } from "@/hooks/use-table-density";
import { getCommonPinningStyles, getPinnedEdge } from "@/lib/data-table";
import type { AppRow, AppTable, AppTableState } from "@/lib/table-features";

/**
 * The slices `DataTable` subscribes to itself, instead of at the `useTable`
 * boundary: they change on every mousemove while a column is being resized, and
 * only the markup below reads them. Module-scoped so the subscription survives
 * re-renders.
 */
const selectLayoutState = (state: AppTableState) => ({
  columnPinning: state.columnPinning,
  columnResizing: state.columnResizing,
  columnSizing: state.columnSizing,
});

interface DataTableProps<TData extends RowData>
  extends React.ComponentProps<"div"> {
  actionBar?: React.ReactNode;
  /** Card lines chosen by the user, or `null` for the columns' `meta.mobile` roles. */
  cardFields?: string[] | null;
  /** Shown in place of the rows when there are none. */
  emptyState?: React.ReactNode;
  /** Enables drag-and-drop row reordering. */
  enableReorder?: boolean;
  getRowLabel?: (row: AppRow<TData>) => string;
  /**
   * Extra attributes for each body row, e.g. a click handler and a cursor.
   * Kept generic so every row behaviour stays with the caller.
   */
  getRowProps?: (row: AppRow<TData>) => React.ComponentProps<"tr">;
  isSelectable?: boolean;
  /** `"cards"` renders each row as a card instead of a table row. */
  layout?: "table" | "cards";
  /** Called with the row ids in their new order after a drag. */
  onReorder?: (orderedIds: string[]) => void;
  /** Row-actions control rendered at the end of each card. */
  renderRowActions?: (row: AppRow<TData>) => React.ReactNode;
  table: AppTable<TData>;
  totalCount?: number;
}

/**
 * Row state as a custom property rather than a background.
 *
 * Every cell paints an opaque background inline (pinned columns must be opaque
 * for unpinned ones to scroll under them), and a `<td>` paints above its
 * `<tr>` — so a background set on the row is invisible. These set `--row-bg`,
 * which the cells' own `background` reads through `getCommonPinningStyles`.
 * The stock `hover:bg-muted/50` on `TableRow` stays where it is and still
 * covers tables that do not paint their cells.
 */
const ROW_STATE_STYLES =
  "hover:[--row-bg:color-mix(in_oklab,var(--muted)_50%,var(--background))] data-[state=selected]:[--row-bg:var(--muted)]";

// Compact reads from the tbody, never the table: `data-density="compact"` also
// switches off the 44 px touch lift for controls inside it (see app.css), which
// the toolbar and pagination must keep.
const COMPACT_CELL = "group-data-[density=compact]/body:py-1";

const ALIGN_END_CELL = "text-end tabular-nums";
const ALIGN_END_HEAD = "text-end [&>div]:justify-end";

const SCROLL_EDGE_SHADOWS =
  "[&[data-scroll-start]_[data-pinned-edge=start]]:shadow-[4px_0_6px_-4px_var(--border)] [&[data-scroll-end]_[data-pinned-edge=end]]:shadow-[-4px_0_6px_-4px_var(--border)] rtl:[&[data-scroll-start]_[data-pinned-edge=start]]:shadow-[-4px_0_6px_-4px_var(--border)] rtl:[&[data-scroll-end]_[data-pinned-edge=end]]:shadow-[4px_0_6px_-4px_var(--border)]";

/**
 * Whether the table's horizontal scroller has content hidden past either edge,
 * so a pinned column only casts a shadow while something scrolls under it.
 */
function useScrollEdges(layout: "table" | "cards") {
  const wrapperRef = React.useRef<HTMLDivElement>(null);
  const [edges, setEdges] = React.useState({ end: false, start: false });

  // biome-ignore lint/correctness/useExhaustiveDependencies: the scroller only exists in the table layout, so re-bind when the layout switches
  React.useEffect(() => {
    const scroller = wrapperRef.current?.querySelector<HTMLElement>(
      '[data-slot="table-container"]'
    );
    if (!scroller) {
      return;
    }

    const update = () => {
      const next = {
        end:
          Math.abs(scroller.scrollLeft) + scroller.clientWidth <
          scroller.scrollWidth - 1,
        start: Math.abs(scroller.scrollLeft) > 0,
      };
      setEdges((previous) =>
        previous.start === next.start && previous.end === next.end
          ? previous
          : next
      );
    };

    update();
    scroller.addEventListener("scroll", update, { passive: true });
    const observer =
      typeof ResizeObserver === "undefined"
        ? undefined
        : new ResizeObserver(update);
    observer?.observe(scroller);
    const tableNode = scroller.firstElementChild;
    if (tableNode) {
      observer?.observe(tableNode);
    }

    return () => {
      scroller.removeEventListener("scroll", update);
      observer?.disconnect();
    };
  }, [layout]);

  return { edges, wrapperRef };
}

function DraggableRow<TData extends RowData>({
  row,
  rowProps,
}: {
  row: AppRow<TData>;
  rowProps?: React.ComponentProps<"tr">;
}) {
  const direction = useDirection();
  const {
    attributes,
    listeners,
    setNodeRef,
    transform,
    transition,
    isDragging,
  } = useSortable({ id: row.id });

  return (
    <TableRow
      {...rowProps}
      className={cn(
        ROW_STATE_STYLES,
        isDragging && "relative z-10 [--row-bg:var(--muted)]",
        rowProps?.className
      )}
      data-state={row.getIsSelected() && "selected"}
      ref={setNodeRef}
      style={{
        transform: CSS.Transform.toString(transform),
        transition,
        ...rowProps?.style,
      }}
    >
      <TableCell className="w-8 px-1">
        <button
          aria-label="Drag to reorder"
          className="text-muted-foreground hover:text-foreground flex cursor-grab items-center justify-center active:cursor-grabbing"
          type="button"
          {...attributes}
          {...listeners}
        >
          <GripVertical className="h-4 w-4" />
        </button>
      </TableCell>
      {row.getVisibleCells().map((cell) => (
        <TableCell
          className={cn(
            COMPACT_CELL,
            cell.column.columnDef.meta?.align === "end" && ALIGN_END_CELL
          )}
          data-pinned-edge={getPinnedEdge(cell.column)}
          key={cell.id}
          style={{
            ...getCommonPinningStyles({ column: cell.column, direction }),
          }}
        >
          <FlexRender cell={cell} />
        </TableCell>
      ))}
    </TableRow>
  );
}

export function DataTable<TData extends RowData>({
  table,
  actionBar,
  cardFields,
  emptyState,
  isSelectable = false,
  children,
  className,
  totalCount,
  enableReorder = false,
  getRowLabel,
  getRowProps,
  layout = "table",
  onReorder,
  renderRowActions,
  ...props
}: DataTableProps<TData>) {
  const rows = table.getRowModel().rows;
  const rowIds = rows.map((row) => row.id);

  const direction = useDirection();
  const { edges, wrapperRef } = useScrollEdges(layout);
  const { density } = useTableDensity();

  const columnResizeEnabled = table.options.enableColumnResizing ?? false;

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 5 } }),
    useSensor(KeyboardSensor)
  );

  const onDragEnd = (event: DragEndEvent) => {
    const { active, over } = event;
    if (!over || active.id === over.id) {
      return;
    }
    const oldIndex = rowIds.indexOf(String(active.id));
    const newIndex = rowIds.indexOf(String(over.id));
    if (oldIndex === -1 || newIndex === -1) {
      return;
    }
    const next = [...rowIds];
    next.splice(newIndex, 0, next.splice(oldIndex, 1)[0]);
    onReorder?.(next);
  };

  const renderBody = () => (
    <TableBody
      className="group/body"
      data-density={density === "compact" ? "compact" : undefined}
    >
      {rows.length ? (
        rows.map((row) => {
          const rowProps = getRowProps?.(row);

          return enableReorder ? (
            <DraggableRow key={row.id} row={row} rowProps={rowProps} />
          ) : (
            <TableRow
              {...rowProps}
              className={cn(ROW_STATE_STYLES, rowProps?.className)}
              data-state={row.getIsSelected() && "selected"}
              key={row.id}
            >
              {row.getVisibleCells().map((cell) => (
                <TableCell
                  className={cn(
                    COMPACT_CELL,
                    cell.column.columnDef.meta?.align === "end" &&
                      ALIGN_END_CELL
                  )}
                  data-pinned-edge={getPinnedEdge(cell.column)}
                  key={cell.id}
                  style={{
                    ...getCommonPinningStyles({
                      column: cell.column,
                      direction,
                    }),
                  }}
                >
                  <FlexRender cell={cell} />
                </TableCell>
              ))}
            </TableRow>
          );
        })
      ) : (
        <TableRow>
          <TableCell
            className="p-0"
            colSpan={table.getAllColumns().length + (enableReorder ? 1 : 0)}
          >
            {emptyState ?? (
              <p className="h-24 content-center text-center">No results.</p>
            )}
          </TableCell>
        </TableRow>
      )}
    </TableBody>
  );

  // `SortableContext` renders no DOM node, so it's safe inside `<table>`; the
  // `DndContext` below renders hidden accessibility divs, so it must wrap the
  // table from the outside — a `<div>` child of `<table>` is invalid HTML and
  // breaks SSR hydration.
  const renderTableEl = () => (
    // When resizing is enabled the table drives explicit column widths, so let
    // it grow past the container (horizontal scroll) instead of squeezing
    // columns.
    <Table
      style={
        columnResizeEnabled ? { minWidth: table.getTotalSize() } : undefined
      }
    >
      <TableHeader>
        {table.getHeaderGroups().map((headerGroup) => (
          <TableRow key={headerGroup.id}>
            {enableReorder && <TableHead className="w-8" />}
            {headerGroup.headers.map((header) => {
              const canResize =
                columnResizeEnabled && header.column.getCanResize();
              return (
                <TableHead
                  className={cn(
                    canResize && "group/th",
                    header.column.columnDef.meta?.align === "end" &&
                      ALIGN_END_HEAD
                  )}
                  colSpan={header.colSpan}
                  data-pinned-edge={getPinnedEdge(header.column)}
                  key={header.id}
                  style={{
                    ...getCommonPinningStyles({
                      column: header.column,
                      direction,
                    }),
                  }}
                >
                  {header.isPlaceholder ? null : <FlexRender header={header} />}
                  {canResize && (
                    <button
                      aria-label={`Resize ${header.column.id} column`}
                      className={cn(
                        "absolute end-0 top-0 z-20 flex h-full w-2 cursor-col-resize touch-none items-center justify-center opacity-0 transition-opacity select-none group-hover/th:opacity-100 hover:opacity-100 focus-visible:opacity-100",
                        header.column.getIsResizing() && "opacity-100"
                      )}
                      onDoubleClick={() => header.column.resetSize()}
                      onMouseDown={header.getResizeHandler()}
                      onTouchStart={header.getResizeHandler()}
                      type="button"
                    >
                      <span
                        className={cn(
                          "bg-border group-hover/th:bg-muted-foreground h-4/6 w-0.5 rounded-full transition-colors",
                          header.column.getIsResizing() && "bg-primary"
                        )}
                      />
                    </button>
                  )}
                </TableHead>
              );
            })}
          </TableRow>
        ))}
      </TableHeader>
      {enableReorder ? (
        <SortableContext items={rowIds} strategy={verticalListSortingStrategy}>
          {renderBody()}
        </SortableContext>
      ) : (
        renderBody()
      )}
    </Table>
  );

  // Pinning and resizing re-render only this subtree, not the page that owns
  // the table instance.
  const tableEl = (
    <table.Subscribe selector={selectLayoutState}>
      {() => renderTableEl()}
    </table.Subscribe>
  );

  return (
    <div className={cn("flex w-full flex-col gap-2.5", className)} {...props}>
      {children}
      {layout === "cards" ? (
        (() => {
          const cards = (
            <DataTableCards
              cardFields={cardFields}
              emptyState={emptyState}
              enableReorder={enableReorder}
              getRowLabel={getRowLabel}
              getRowProps={getRowProps}
              renderRowActions={renderRowActions}
              table={table}
            />
          );

          return enableReorder ? (
            <DndContext
              collisionDetection={closestCenter}
              modifiers={[restrictToVerticalAxis]}
              onDragEnd={onDragEnd}
              sensors={sensors}
            >
              {cards}
            </DndContext>
          ) : (
            cards
          );
        })()
      ) : (
        <div
          className={cn(
            "overflow-hidden rounded-md border",
            SCROLL_EDGE_SHADOWS
          )}
          data-scroll-end={edges.end ? "" : undefined}
          data-scroll-start={edges.start ? "" : undefined}
          ref={wrapperRef}
        >
          {enableReorder ? (
            <DndContext
              collisionDetection={closestCenter}
              modifiers={[restrictToVerticalAxis]}
              onDragEnd={onDragEnd}
              sensors={sensors}
            >
              {tableEl}
            </DndContext>
          ) : (
            tableEl
          )}
        </div>
      )}
      <div className="flex flex-col gap-2.5">
        <DataTablePagination
          isSelectable={isSelectable}
          table={table}
          totalCount={totalCount}
        />
        {actionBar &&
          table.getFilteredSelectedRowModel().rows.length > 0 &&
          actionBar}
      </div>
    </div>
  );
}
