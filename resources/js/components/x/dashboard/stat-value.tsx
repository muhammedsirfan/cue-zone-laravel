import { cn } from "cn";
import type { ComponentProps } from "react";

/** The headline number on a stat card — one size so every dashboard reads the same. */
export function StatValue({ className, ...props }: ComponentProps<"p">) {
  return (
    <p
      className={cn(
        "text-[28px] leading-tight font-semibold tabular-nums",
        className
      )}
      {...props}
    />
  );
}
