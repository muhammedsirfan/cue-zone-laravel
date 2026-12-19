import { cn } from "cn";
import type { ReactNode } from "react";
import { formatDate, formatDateTime, formatTime } from "@/lib/datetime";
import { useIsCardCell } from "./use-cell-editable";

export type DateTimeCellProps = {
  value: string | null;
  /** `datetime` shows the date bold and the time muted under it. */
  mode?: "date" | "datetime";
  /** Replaces the time line, for example "12 days left". */
  relative?: ReactNode;
  /** Shown muted when there is no value, for example "Never". */
  emptyLabel?: string;
};

/** Read-only counterpart of the editable `DateCell`. */
export function DateTimeCell({
  value,
  mode = "datetime",
  relative,
  emptyLabel = "—",
}: DateTimeCellProps) {
  const inCard = useIsCardCell();

  if (!value) {
    return <span className="text-muted-foreground">{emptyLabel}</span>;
  }

  const full = mode === "date" ? formatDate(value) : formatDateTime(value);
  const secondary =
    relative ?? (mode === "datetime" ? formatTime(value) : null);

  return (
    <time
      className={cn(
        "flex min-w-0 gap-x-1.5",
        inCard ? "flex-wrap items-baseline" : "flex-col"
      )}
      dateTime={value}
      title={full}
    >
      <span className="font-medium">{formatDate(value)}</span>
      {secondary ? (
        <span className="text-muted-foreground text-xs">{secondary}</span>
      ) : null}
    </time>
  );
}
