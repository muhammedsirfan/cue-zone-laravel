import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { NameLink } from "./name-link";
import { useIsCardCell } from "./use-cell-editable";

export type IdentityCellProps = {
  icon?: LucideIcon;
  /** Replaces `icon`, for a photo or initials. */
  avatar?: ReactNode;
  title: string;
  href?: string;
  /** A card opened from the linked title on hover or focus; ignored without `href`. */
  hoverCard?: ReactNode;
  badge?: ReactNode;
  subline?: ReactNode;
  /** Shown under the title on a phone card only, where `subline` is dropped. */
  cardSubline?: ReactNode;
  /** One line with an ellipsis and the full title as a tooltip. Default true. */
  truncate?: boolean;
  /** Sets the subline in monospace, for codes and references. */
  monoSubline?: boolean;
};

/** Who or what the row is. On a phone card only the title line is shown, plus `cardSubline`: the card has its own subtitle slot. */
export function IdentityCell({
  icon: Icon,
  avatar,
  title,
  href,
  hoverCard,
  badge,
  subline,
  cardSubline,
  truncate = true,
  monoSubline = false,
}: IdentityCellProps) {
  const inCard = useIsCardCell();
  const titleClass = cn(
    "min-w-0 font-medium",
    truncate ? "truncate" : "wrap-break-word whitespace-normal"
  );
  const titleTitle = truncate ? title : undefined;

  return (
    <span className="flex min-w-0 items-center gap-2">
      {avatar ??
        (Icon ? (
          <Icon
            aria-hidden="true"
            className="text-muted-foreground size-4 shrink-0"
          />
        ) : null)}
      <span className="flex min-w-0 flex-col">
        <span className="flex min-w-0 items-center gap-1.5">
          {href ? (
            <NameLink
              className={cn(titleClass, "hover:underline")}
              hoverCard={hoverCard}
              href={href}
              title={titleTitle}
            >
              {title}
            </NameLink>
          ) : (
            <span className={titleClass} title={titleTitle}>
              {title}
            </span>
          )}
          {badge}
        </span>
        {cardSubline && inCard ? (
          <span className="flex min-w-0 items-center">{cardSubline}</span>
        ) : null}
        {subline && !inCard ? (
          <span
            className={cn(
              "text-muted-foreground min-w-0 text-xs",
              truncate ? "truncate" : "wrap-break-word whitespace-normal",
              monoSubline && "font-mono"
            )}
          >
            {subline}
          </span>
        ) : null}
      </span>
    </span>
  );
}
