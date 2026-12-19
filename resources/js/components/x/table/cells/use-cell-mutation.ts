import { useHttp } from "@inertiajs/react";
import { useContext, useEffect, useRef, useState } from "react";
import { toast } from "@/lib/toast";
import { CellSavedContext } from "./use-cell-editable";

/** Primitive values a cell can persist over the wire. */
type CellValue = boolean | number | string | null;

type CellForm = {
  field: string;
  value: CellValue;
};

type CellResponse = {
  value: CellValue;
};

export type UseCellMutationOptions<TValue extends CellValue> = {
  /** Endpoint to PATCH, e.g. "/admin/users/123/cell". */
  url: string;
  /** Field being edited, e.g. "name". */
  field: string;
  /** Current server value. */
  value: TValue;
  /** Called after a successful save with the persisted value. */
  onSaved?: (value: TValue) => void;
};

export type UseCellMutationResult<TValue extends CellValue> = {
  /** Optimistic display value. */
  value: TValue;
  /** Persist the next value, optimistically updating and rolling back on failure. */
  save: (next: TValue) => Promise<void>;
  /** Whether a save request is in flight. */
  processing: boolean;
  /** First validation/save error message, if any. */
  error?: string;
};

/**
 * Shared abstraction for a single editable table cell. Hides the optimistic
 * update, rollback, and toast plumbing behind a small, typed API.
 */
export function useCellMutation<TValue extends CellValue>(
  opts: UseCellMutationOptions<TValue>
): UseCellMutationResult<TValue> {
  const { url, field, value, onSaved } = opts;

  const [current, setCurrent] = useState<TValue>(value);

  const http = useHttp<CellForm, CellResponse>("patch", url, {
    field,
    value,
  });

  const { processing } = http;

  // Track the last server value we synced from so we only overwrite the
  // (optimistic) display value when the server value genuinely changes — e.g.
  // a table refresh or an external edit. Crucially we do NOT re-sync when a
  // save finishes, otherwise a successful optimistic update would be reverted
  // back to the stale prop.
  const lastServerValue = useRef<TValue>(value);
  useEffect(() => {
    if (value !== lastServerValue.current) {
      lastServerValue.current = value;
      setCurrent(value);
    }
  }, [value]);

  const errorEntries = Object.values(http.errors) as (string | undefined)[];
  const error = errorEntries.find((entry) => typeof entry === "string");

  const onSavedRef = useRef(onSaved);
  onSavedRef.current = onSaved;
  const onCellSaved = useContext(CellSavedContext);

  const save = async (next: TValue): Promise<void> => {
    const previous = current;
    const failed = (serverMessage?: string) => {
      setCurrent(previous);

      if (serverMessage) {
        toast.error(serverMessage);
        return;
      }

      toast.error("Failed to save", {
        action: {
          label: "Retry",
          onClick: () => {
            save(next);
          },
        },
      });
    };

    setCurrent(next);
    http.setData({ field, value: next });

    try {
      await http.patch(url, {
        onError: (errors) =>
          failed(
            (Object.values(errors) as unknown[])
              .filter((entry): entry is string => typeof entry === "string")
              .join(" ") || undefined
          ),
        onSuccess: () => {
          // Adopt the saved value as the new baseline so the optimistic value
          // sticks and future server syncs compare against it.
          lastServerValue.current = next;
          setCurrent(next);
          onSavedRef.current?.(next);
          onCellSaved?.();
        },
      });
    } catch {
      failed();
    }
  };

  return {
    error,
    processing,
    save,
    value: current,
  };
}
