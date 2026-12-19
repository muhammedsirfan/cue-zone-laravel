import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { StatusBadge, type StatusTone } from "@/components/x/status-badge";

export type StatusFlag = {
  icon: LucideIcon;
  /** Accessible name and tooltip, for example "Locked". */
  label: string;
  tone?: StatusTone;
};

export type StatusCellProps = {
  label: string;
  tone: StatusTone;
  flags?: StatusFlag[];
  /** Context under the badge: next step, reason, since. */
  sub?: ReactNode;
};

const FLAG_TEXT: Record<StatusTone, string> = {
  brand: "text-primary",
  danger: "text-destructive",
  info: "text-info",
  neutral: "text-muted-foreground",
  success: "text-success",
  warning: "text-warning",
};

/** State plus context: the badge, small flag chips and an optional line. */
export function StatusCell({ label, tone, flags = [], sub }: StatusCellProps) {
  return (
    <span className="flex min-w-0 flex-col items-start gap-1">
      <span className="flex flex-wrap items-center gap-1.5">
        <StatusBadge tone={tone}>{label}</StatusBadge>
        {flags.map(({ icon: Icon, label: flagLabel, tone: flagTone }) => (
          <span
            className={cn(
              "inline-flex size-5 items-center justify-center rounded-full border",
              FLAG_TEXT[flagTone ?? "neutral"]
            )}
            key={flagLabel}
            title={flagLabel}
          >
            <Icon aria-hidden="true" className="size-3" />
            <span className="sr-only">{flagLabel}</span>
          </span>
        ))}
      </span>
      {sub ? (
        <span className="text-muted-foreground min-w-0 text-xs break-words whitespace-normal">
          {sub}
        </span>
      ) : null}
    </span>
  );
}
