import {
  closestCenter,
  DndContext,
  type DragEndEvent,
  KeyboardSensor,
  PointerSensor,
  useSensor,
  useSensors,
} from "@dnd-kit/core";
import { restrictToParentElement } from "@dnd-kit/modifiers";
import {
  arrayMove,
  SortableContext,
  sortableKeyboardCoordinates,
  useSortable,
  verticalListSortingStrategy,
} from "@dnd-kit/sortable";
import { CSS } from "@dnd-kit/utilities";
import { cn } from "cn";
import { GripVertical, Plus, X } from "lucide-react";
import { nanoid } from "nanoid";
import {
  type ClipboardEvent,
  type Dispatch,
  type KeyboardEvent,
  type ReactNode,
  type SetStateAction,
  useCallback,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import {
  FieldError,
  FieldLegend,
  FieldSet,
} from "@/components/shadcn/ui/field";
import { Separator } from "@/components/shadcn/ui/separator";
import { useXField } from "../use-x-field";
import { useXFormLabels, type XFormLabels } from "../use-x-form-labels";

type XFormRepeaterProps = {
  name: string;
  label?: string;
  wrapperClassName?: string;
  itemClassName?: string;
  addButtonText?: string;
  showRemoveButton?: boolean;
  showAddButton?: boolean;
  /** Drag rows to reorder them. */
  sortable?: boolean;
  maxItems?: number;
  minItems?: number;
  /**
   * Value for a newly added row. An object for a group of fields, or a scalar
   * (`""`, `0`) for a list of single values bound as `${name}.${index}`.
   */
  defaultItem?: unknown;
  labels?: Partial<XFormLabels>;
  /**
   * Spreadsheet-style entry: Enter in a text field moves to the next row, and
   * adds one when on the last — so a run of lines never needs the mouse.
   */
  keyboard?: boolean;
  /**
   * Row keys, in column order, that pasted tab-separated text fills — so lines
   * copied from Excel or Sheets become rows. A numeric default makes that
   * column numeric ("₹1,200" pastes as 1200).
   */
  pasteColumns?: string[];
  /**
   * Render prop for each row. `index` is the row index; nested field names are
   * `${name}.${index}.${childName}`, or `${name}.${index}` for a scalar row.
   */
  children: (index: number) => ReactNode;
};

/**
 * Stable identities for rows, so a row keeps its React subtree (and any
 * uncommitted editor/dropdown state) when rows above it are removed or
 * reordered. Ids live only for the lifetime of the component.
 *
 * Kept in state rather than grown from a ref during render: mutating a ref
 * while rendering is an impure render, and under StrictMode's double-invoke it
 * minted two ids per row before trimming back. Reconciling in a layout effect
 * keeps the mutation out of render while still assigning ids before paint.
 */
function useRowKeys(
  length: number
): [string[], Dispatch<SetStateAction<string[]>>] {
  const [keys, setKeys] = useState<string[]>(() =>
    Array.from({ length }, () => nanoid())
  );

  useLayoutEffect(() => {
    setKeys((previous) => {
      if (previous.length === length) {
        return previous;
      }
      if (previous.length > length) {
        return previous.slice(0, length);
      }
      return [
        ...previous,
        ...Array.from({ length: length - previous.length }, () => nanoid()),
      ];
    });
  }, [length]);

  // During the render that first sees a longer array the effect has not run
  // yet, so top up locally. Returning a short list would make React key rows
  // as `undefined` and collapse them onto one another.
  if (keys.length < length) {
    return [
      [
        ...keys,
        ...Array.from(
          { length: length - keys.length },
          (_, index) => `pending-${index}`
        ),
      ],
      setKeys,
    ];
  }
  return [keys.length > length ? keys.slice(0, length) : keys, setKeys];
}

type RowProps = {
  index: number;
  children: ReactNode;
  removeButton: ReactNode;
  showSeparator: boolean;
  itemClassName: string;
  indented: boolean;
};

function RowBody({
  index,
  children,
  removeButton,
  showSeparator,
  itemClassName,
  indented,
  dragHandle,
}: RowProps & { dragHandle?: ReactNode }) {
  return (
    <>
      <CardContent className="relative p-4" data-repeater-row={index}>
        <div
          className={cn(
            "grid grid-cols-2 gap-4",
            indented && "ps-8",
            itemClassName
          )}
        >
          {children}
        </div>
        {dragHandle}
        {removeButton}
      </CardContent>
      {showSeparator && <Separator className="my-0" />}
    </>
  );
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === "object" && !Array.isArray(value);
}

/** A row that can be dragged. Only rendered inside a `DndContext`. */
function SortableRow({
  id,
  dragLabel,
  ...row
}: RowProps & { id: string; dragLabel: string }) {
  const {
    attributes,
    isDragging,
    listeners,
    setNodeRef,
    transform,
    transition,
  } = useSortable({ id });

  return (
    <div
      className={cn("relative", isDragging && "z-10 opacity-80 select-none")}
      ref={setNodeRef}
      style={{ transform: CSS.Transform.toString(transform), transition }}
    >
      <RowBody
        {...row}
        dragHandle={
          <Button
            className="text-muted-foreground absolute start-0 top-0 cursor-grab rounded-s-none rounded-t-none border-s-0 border-t-0 !px-2 active:cursor-grabbing"
            size="sm"
            type="button"
            variant="outline"
            {...attributes}
            {...listeners}
            aria-label={dragLabel}
          >
            <GripVertical className="size-4" />
          </Button>
        }
      />
    </div>
  );
}

/**
 * Form-bound repeater managing an array field on `data[name]`. Nested fields
 * bind by dot-path (`${name}.${index}.${childName}`), rows can be dragged to
 * reorder, and both object rows and scalar rows are supported.
 */
export function XFormRepeater({
  name,
  label,
  wrapperClassName,
  itemClassName = "",
  addButtonText,
  showRemoveButton = true,
  showAddButton = true,
  sortable = false,
  maxItems = 100,
  minItems = 0,
  defaultItem = {},
  labels: labelOverrides,
  keyboard = false,
  pasteColumns,
  children,
}: XFormRepeaterProps) {
  const labels = useXFormLabels(labelOverrides);
  const field = useXField<unknown[]>(name);

  const items: unknown[] = Array.isArray(field.value) ? field.value : [];
  const [rowKeys, setRowKeys] = useRowKeys(items.length);
  const isRequired = minItems > 0;

  const sensors = useSensors(
    useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
    useSensor(KeyboardSensor, {
      coordinateGetter: sortableKeyboardCoordinates,
    })
  );

  const addItem = () => {
    if (items.length >= maxItems) {
      return;
    }

    // Object rows are cloned so rows never share a reference; scalars pass through.
    const next =
      defaultItem !== null && typeof defaultItem === "object"
        ? { ...(defaultItem as Record<string, unknown>) }
        : defaultItem;

    field.setValue([...items, next]);
  };

  const removeItem = (index: number) => {
    if (items.length <= minItems) {
      return;
    }

    setRowKeys((previous) =>
      previous.filter((_, position) => position !== index)
    );
    field.setValueAndValidate(
      items.filter((_, position) => position !== index)
    );
  };

  const handleDragEnd = useCallback(
    (event: DragEndEvent) => {
      const { active, over } = event;

      if (!over || active.id === over.id) {
        return;
      }

      const from = rowKeys.indexOf(String(active.id));
      const to = rowKeys.indexOf(String(over.id));

      if (from === -1 || to === -1) {
        return;
      }

      setRowKeys(arrayMove(rowKeys, from, to));
      field.setValue(arrayMove(items, from, to));
    },
    [field, items, rowKeys, setRowKeys]
  );

  const listRef = useRef<HTMLDivElement>(null);
  const [focusRow, setFocusRow] = useState<number | null>(null);

  useEffect(() => {
    if (focusRow === null) {
      return;
    }
    const frame = requestAnimationFrame(() => {
      listRef.current
        ?.querySelector<HTMLElement>(
          `[data-repeater-row="${focusRow}"] input:not([type="hidden"]), [data-repeater-row="${focusRow}"] textarea`
        )
        ?.focus();
      setFocusRow(null);
    });

    return () => cancelAnimationFrame(frame);
  }, [focusRow]);

  const rowOf = (target: EventTarget): number | null => {
    const row = (target as HTMLElement).closest?.("[data-repeater-row]");

    return row ? Number(row.getAttribute("data-repeater-row")) : null;
  };

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const target = event.target as HTMLElement;
    if (
      event.defaultPrevented ||
      !keyboard ||
      event.key !== "Enter" ||
      event.shiftKey ||
      event.nativeEvent.isComposing ||
      target.tagName !== "INPUT"
    ) {
      return;
    }
    const index = rowOf(target);
    if (index === null) {
      return;
    }
    event.preventDefault();

    if (index === items.length - 1) {
      if (items.length >= maxItems) {
        return;
      }
      addItem();
    }
    setFocusRow(index + 1);
  };

  const onPaste = (event: ClipboardEvent<HTMLDivElement>) => {
    if (event.defaultPrevented || !pasteColumns?.length) {
      return;
    }
    const text = event.clipboardData.getData("text/plain");
    if (!(text.includes("\t") || text.trim().includes("\n"))) {
      return;
    }
    const index = rowOf(event.target);
    if (index === null) {
      return;
    }
    event.preventDefault();

    const template =
      defaultItem !== null && typeof defaultItem === "object"
        ? (defaultItem as Record<string, unknown>)
        : {};
    const pasted = text
      .replaceAll("\r", "")
      .split("\n")
      .filter((line) => line.trim() !== "")
      .map((line) => {
        const cells = line.split("\t");
        const row: Record<string, unknown> = {};
        pasteColumns.forEach((key, column) => {
          const cell = cells[column]?.trim();
          if (cell === undefined || cell === "") {
            return;
          }
          row[key] =
            typeof template[key] === "number"
              ? Number(cell.replace(/[^\d.-]/gu, "")) || 0
              : cell;
        });

        return row;
      });

    const next = [...items];
    pasted.slice(0, maxItems - index).forEach((cells, offset) => {
      const existing = items[index + offset];
      next[index + offset] = {
        ...template,
        ...(isRecord(existing) ? existing : {}),
        ...cells,
      };
    });
    field.setValueAndValidate(next);
  };

  const canAdd = showAddButton && items.length < maxItems;
  const addLabel = addButtonText ?? labels.addItem;

  const addButton = (
    <Button
      className="flex items-center gap-1"
      onClick={addItem}
      size="sm"
      type="button"
      variant="outline"
    >
      <Plus className="size-4" />
      {addLabel}
    </Button>
  );

  const rowProps = (index: number): RowProps => ({
    children: children(index),
    indented: sortable,
    index,
    itemClassName,
    removeButton:
      showRemoveButton && items.length > minItems ? (
        <Button
          aria-label={labels.removeItem}
          className="text-destructive hover:text-destructive absolute end-0 top-0 rounded-e-none rounded-t-none border-e-0 border-t-0 !px-2"
          onClick={() => removeItem(index)}
          size="sm"
          type="button"
          variant="outline"
        >
          <X className="size-4" />
        </Button>
      ) : null,
    showSeparator: index + 1 < items.length,
  });

  const rows = items.map((_, index) =>
    sortable ? (
      <SortableRow
        {...rowProps(index)}
        dragLabel={labels.reorderItem}
        id={rowKeys[index]}
        key={rowKeys[index]}
      />
    ) : (
      <RowBody {...rowProps(index)} key={rowKeys[index]} />
    )
  );

  return (
    <FieldSet
      className={cn("col-span-full gap-4", wrapperClassName)}
      data-invalid={field.error ? true : undefined}
    >
      {label && (
        <div className="mb-0 flex items-center justify-between">
          <FieldLegend className="mb-0" variant="label">
            {label}
            {isRequired ? (
              <span aria-hidden="true" className="text-destructive">
                *
              </span>
            ) : (
              <span className="text-muted-foreground text-xs font-normal">
                {" "}
                {labels.optional}
              </span>
            )}
          </FieldLegend>
          {canAdd && addButton}
        </div>
      )}

      {items.length > 0 && (
        <Card
          className="relative gap-0 space-y-0 overflow-hidden py-0 shadow-none"
          onKeyDown={onKeyDown}
          onPaste={onPaste}
          ref={listRef}
        >
          {sortable ? (
            <DndContext
              collisionDetection={closestCenter}
              modifiers={[restrictToParentElement]}
              onDragEnd={handleDragEnd}
              sensors={sensors}
            >
              <SortableContext
                items={rowKeys}
                strategy={verticalListSortingStrategy}
              >
                {rows}
              </SortableContext>
            </DndContext>
          ) : (
            rows
          )}
        </Card>
      )}

      {!label && canAdd && (
        <Button
          className="flex w-full items-center gap-2"
          onClick={addItem}
          type="button"
          variant="outline"
        >
          <Plus className="size-4" />
          {addLabel}
        </Button>
      )}

      <FieldError>{field.error}</FieldError>
    </FieldSet>
  );
}
