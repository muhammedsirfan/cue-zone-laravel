import { cn } from "cn";
import type { ComponentProps } from "react";
import { Badge } from "@/components/shadcn/ui/badge";

export type StatusTone =
  | "success"
  | "warning"
  | "danger"
  | "info"
  | "neutral"
  | "brand";

export type StatusBadgeProps = Omit<ComponentProps<typeof Badge>, "variant"> & {
  tone: StatusTone;
};

/** The `success`, `warning` and `info` colours are theme tokens, so a project recolours them in `project.css`. */
const TONE_STYLES: Record<
  StatusTone,
  {
    className?: string;
    variant: "default" | "destructive" | "outline" | "secondary";
  }
> = {
  brand: { variant: "default" },
  danger: { variant: "destructive" },
  info: {
    className:
      "border-transparent bg-info/12 text-info ring-1 ring-info/20 ring-inset dark:bg-info/20",
    variant: "outline",
  },
  neutral: { variant: "secondary" },
  success: {
    className:
      "border-transparent bg-success/12 text-success ring-1 ring-success/20 ring-inset dark:bg-success/20",
    variant: "outline",
  },
  warning: {
    className:
      "border-transparent bg-warning/12 text-warning ring-1 ring-warning/20 ring-inset dark:bg-warning/20",
    variant: "outline",
  },
};

export function StatusBadge({ tone, className, ...props }: StatusBadgeProps) {
  const { className: toneClassName, variant } =
    TONE_STYLES[tone] ?? TONE_STYLES.neutral;

  return (
    <Badge
      className={cn("rounded-full", toneClassName, className)}
      data-tone={tone}
      variant={variant}
      {...props}
    />
  );
}
