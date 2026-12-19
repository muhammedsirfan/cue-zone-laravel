import { cn } from "cn";
import type { LucideIcon } from "lucide-react";
import type { ReactNode } from "react";
import { NameLink } from "./name-link";
import { useIsCardCell } from "./use-cell-editable";

export type PeopleCellPerson = {
  /** Only when the cell mixes kinds of people (customer and engineer); one kind needs no icon. */
  icon?: LucideIcon;
  /** Replaces `icon`, for a photo or a type marker. */
  avatar?: ReactNode;
  name: string;
  /** Shown right after the name. */
  badge?: ReactNode;
  /** A muted second line under the name, for a secondary fact such as a plan. */
  subline?: ReactNode;
  /** The name is a link only when the server sent a target. */
  href?: string;
  /** A card opened from the linked name on hover or focus; ignored without `href`. */
  hoverCard?: ReactNode;
  caption?: string;
};

export type PeopleCellProps = {
  people: PeopleCellPerson[];
  /** Shown muted when the list is empty, for example "Unassigned". */
  emptyLabel?: string;
};

/** One line per person, with an icon only when the caller marks their kind. */
export function PeopleCell({ people, emptyLabel = "—" }: PeopleCellProps) {
  const inCard = useIsCardCell();

  if (people.length === 0) {
    return <span className="text-muted-foreground">{emptyLabel}</span>;
  }

  return (
    <span className="flex min-w-0 flex-col gap-0.5">
      {people.map(
        ({
          icon: Icon,
          avatar,
          name,
          badge,
          subline,
          href,
          hoverCard,
          caption,
        }) => (
          <span
            className="flex min-w-0 items-center gap-1.5"
            key={`${name}-${href ?? ""}`}
          >
            {avatar ??
              (Icon ? (
                <Icon
                  aria-hidden="true"
                  className="text-muted-foreground size-3.5 shrink-0"
                />
              ) : null)}
            <span className="flex min-w-0 flex-col items-start gap-0.5">
              <span
                className={cn(
                  "flex max-w-full min-w-0 flex-wrap gap-x-1.5 gap-y-0.5",
                  inCard ? "flex-col items-start" : "items-center"
                )}
              >
                {href ? (
                  <NameLink
                    className={cn(
                      "max-w-full min-w-0 hover:underline",
                      !inCard && "truncate"
                    )}
                    hoverCard={hoverCard}
                    href={href}
                    title={name}
                  >
                    {name}
                  </NameLink>
                ) : (
                  <span
                    className={cn("max-w-full min-w-0", !inCard && "truncate")}
                    title={name}
                  >
                    {name}
                  </span>
                )}
                {badge}
                {caption ? (
                  <span className="text-muted-foreground shrink-0 text-xs">
                    {caption}
                  </span>
                ) : null}
              </span>
              {subline}
            </span>
          </span>
        )
      )}
    </span>
  );
}
