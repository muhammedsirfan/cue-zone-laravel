import { cn } from "cn";
import type { StatusTone } from "@/components/x/status-badge";

const TONE_CLASSES: Record<StatusTone, string> = {
  brand: "bg-primary",
  danger: "bg-destructive",
  info: "bg-info",
  neutral: "bg-muted-foreground",
  success: "bg-success",
  warning: "bg-warning",
};

/**
 * A thin bar for "value of max". Renders nothing when `max` is not positive:
 * a bar against no denominator says nothing, so callers show the bare value
 * instead. The value is clamped to the bar, never the reported numbers.
 */
export function XProgress({
  value,
  max,
  label,
  tone = "neutral",
  className,
}: {
  value: number;
  max: number;
  /** Accessible name, for example "Credits used today". */
  label: string;
  tone?: StatusTone;
  className?: string;
}) {
  if (!(max > 0)) {
    return null;
  }

  const percent = Math.min(100, Math.max(0, (value / max) * 100));

  return (
    <div
      aria-label={label}
      aria-valuemax={max}
      aria-valuemin={0}
      aria-valuenow={Math.min(max, Math.max(0, value))}
      className={cn(
        "bg-muted h-1.5 w-full overflow-hidden rounded-full",
        className
      )}
      role="progressbar"
    >
      <div
        className={cn("h-full rounded-full", TONE_CLASSES[tone])}
        style={{ width: `${percent}%` }}
      />
    </div>
  );
}
