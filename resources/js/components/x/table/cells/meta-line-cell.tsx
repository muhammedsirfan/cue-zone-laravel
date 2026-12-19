import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { useIsCardCell } from "./use-cell-editable";

export type MetaLineItem = {
  icon: LucideIcon;
  /** Names the icon: sr-only text and a tooltip. Required, an icon never speaks alone. */
  label: string;
  value: ReactNode;
};

export type MetaLineCellProps = {
  items: MetaLineItem[];
  /** Let the line wrap instead of cutting it with an ellipsis. */
  wrap?: boolean;
  /** Items beyond this fold into a "+N" whose tooltip lists them. */
  maxItems?: number;
};

function isPresent(value: ReactNode): boolean {
  return value !== null && value !== undefined && value !== "";
}

function plainText(item: MetaLineItem): string {
  return typeof item.value === "string" || typeof item.value === "number"
    ? `${item.label}: ${item.value}`
    : item.label;
}

/** Several facts on one muted line; empty facts are skipped and an all-empty line renders nothing. */
export function MetaLineCell({
  items,
  wrap = false,
  maxItems,
}: MetaLineCellProps) {
  const inCard = useIsCardCell();
  const wraps = wrap || inCard;
  const present = items.filter((item) => isPresent(item.value));

  if (present.length === 0) {
    return null;
  }

  const shown = maxItems === undefined ? present : present.slice(0, maxItems);
  const rest = present.slice(shown.length);
  const restText = rest.map((item) => plainText(item)).join(", ");

  return (
    <span
      className={cn(
        "text-muted-foreground block min-w-0 text-xs",
        wraps ? "whitespace-normal" : "truncate"
      )}
    >
      {shown.map(({ icon: Icon, label, value }) => (
        <span
          className={cn(
            "me-3 inline-flex items-center gap-1 align-middle last:me-0",
            inCard && "max-w-full break-all"
          )}
          key={label}
          title={label}
        >
          <Icon aria-hidden="true" className="size-3.5 shrink-0" />
          <span className="sr-only">{label}: </span>
          {value}
        </span>
      ))}
      {rest.length > 0 ? (
        <span className="align-middle" title={restText}>
          +{rest.length}
          <span className="sr-only">: {restText}</span>
        </span>
      ) : null}
    </span>
  );
}
