import { cn } from "cn";
import type { ReactNode } from "react";
import { useT } from "@/lib/i18n";
import { useIsCardCell } from "./use-cell-editable";

export type MoneyCellProps = {
  /** The amount as the server formats it. Never rebuilt from a number in the browser. */
  amount: string | null;
  /** Printed after the amount, for example a currency code; nothing is assumed. */
  currency?: string;
  /** Parts are joined with " · " and each stays on one line, so the line wraps only after a separator. */
  caption?: ReactNode | string[];
  /** The regular price, struck through beside a discounted amount. */
  strike?: string | null;
};

/** An amount, aligned to the end on the table and to the start inside a phone card. */
export function MoneyCell({
  amount,
  currency,
  caption,
  strike,
}: MoneyCellProps) {
  const t = useT();
  const inCard = useIsCardCell();
  const captionLine = Array.isArray(caption)
    ? caption.map((part, index) => (
        <span key={part}>
          {index > 0 ? "\u00a0· " : null}
          <span className="whitespace-nowrap">{part}</span>
        </span>
      ))
    : caption;

  if (amount === null) {
    return <span className="text-muted-foreground">—</span>;
  }

  return (
    <span
      className={cn(
        "flex min-w-0 flex-col tabular-nums",
        inCard ? "items-start text-start" : "items-end text-end"
      )}
    >
      <span className="flex items-baseline gap-1.5">
        {strike ? (
          <s className="text-muted-foreground text-xs">
            <span className="sr-only">{t("ui.table.regular_price")}: </span>
            {strike}
          </s>
        ) : null}
        <span className="font-medium">
          {amount}
          {currency ? (
            <>
              {" "}
              <span className="text-muted-foreground text-xs">{currency}</span>
            </>
          ) : null}
        </span>
      </span>
      {captionLine ? (
        <span className="text-muted-foreground text-xs break-words whitespace-normal">
          {captionLine}
        </span>
      ) : null}
    </span>
  );
}
