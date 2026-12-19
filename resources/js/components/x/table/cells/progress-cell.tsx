import type { ReactNode } from "react";
import { XProgress } from "@/components/x/components/x-progress";
import type { StatusTone } from "@/components/x/status-badge";
import { useIsCardCell } from "./use-cell-editable";

export type ProgressCellProps = {
  value: number;
  /** Null or 0 means there is nothing to measure against: the bare value shows. */
  max: number | null;
  /** Defaults to "value / max". */
  valueLabel?: ReactNode;
  /** Accessible name of the bar, for example "Credits used today". */
  label: string;
  tone?: StatusTone;
};

/** A value out of a maximum, with the numbers in text and a bar under them. */
export function ProgressCell({
  value,
  max,
  valueLabel,
  label,
  tone,
}: ProgressCellProps) {
  const inCard = useIsCardCell();
  const hasMax = max !== null && max > 0;
  const text = valueLabel ?? (hasMax ? `${value} / ${max}` : value);

  return (
    <span className="flex min-w-0 flex-col gap-1 tabular-nums">
      <span>{text}</span>
      {hasMax && !inCard ? (
        <XProgress label={label} max={max} tone={tone} value={value} />
      ) : null}
    </span>
  );
}
