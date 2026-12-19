import { cn } from "cn";
import type { ComponentProps } from "react";

/**
 * A phone number shown as text. It always reads left to right, so the "+"
 * stays in front inside Arabic text; `bdi` isolates it from the words around
 * it.
 */
export function XPhoneText({ className, ...props }: ComponentProps<"bdi">) {
  return <bdi className={cn("tabular-nums", className)} dir="ltr" {...props} />;
}
