import { Link } from "@inertiajs/react";
import type { ReactNode } from "react";
import {
  HoverCard,
  HoverCardContent,
  HoverCardTrigger,
} from "@/components/shadcn/ui/hover-card";

const OPEN_DELAY_MS = 300;

/**
 * A name that links to its record. With `hoverCard` the link also opens that card on hover or keyboard focus;
 * the card mounts only while open, so whatever it loads waits for the first open. A tap still follows the link.
 * The native `title` tooltip is dropped then, since it would cover the card.
 */
export function NameLink({
  href,
  className,
  title,
  hoverCard,
  children,
}: {
  href: string;
  className?: string;
  title?: string;
  hoverCard?: ReactNode;
  children: ReactNode;
}) {
  if (!hoverCard) {
    return (
      <Link className={className} href={href} title={title}>
        {children}
      </Link>
    );
  }

  return (
    <HoverCard>
      <HoverCardTrigger
        className={className}
        delay={OPEN_DELAY_MS}
        render={<Link href={href} />}
      >
        {children}
      </HoverCardTrigger>
      <HoverCardContent align="start" className="w-72 text-xs/relaxed">
        {hoverCard}
      </HoverCardContent>
    </HoverCard>
  );
}
