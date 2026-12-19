import { cn } from "cn";
import { ChevronDown } from "lucide-react";
import { type ReactNode, useId, useState } from "react";

type XRecordSectionProps = {
  title: string;
  description?: ReactNode;
  action?: ReactNode;
  /** Shown beside the title; zero is worth saying, so only `undefined` hides it. */
  count?: number;
  collapsible?: boolean;
  defaultOpen?: boolean;
  children: ReactNode;
  className?: string;
};

/**
 * A heading row and its content in a bordered card, with no shadow. Sections
 * stack with the spacing of their parent, not their own margin.
 */
export function XRecordSection({
  title,
  description,
  action,
  count,
  collapsible = false,
  defaultOpen = true,
  children,
  className,
}: XRecordSectionProps) {
  const [open, setOpen] = useState(defaultOpen);
  const contentId = useId();
  const expanded = !collapsible || open;

  const heading = (
    <>
      <h2 className="text-base font-semibold">{title}</h2>
      {count === undefined ? null : (
        <span className="text-muted-foreground text-sm tabular-nums">
          {count}
        </span>
      )}
    </>
  );

  return (
    <section
      className={cn(
        "bg-card flex flex-col gap-3 rounded-lg border p-4",
        className
      )}
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        {collapsible ? (
          <button
            aria-controls={contentId}
            aria-expanded={open}
            className="flex items-center gap-2 text-start"
            onClick={() => setOpen((current) => !current)}
            type="button"
          >
            {heading}
            <ChevronDown
              aria-hidden
              className={cn(
                "text-muted-foreground size-4 transition-transform",
                !open && "-rotate-90 rtl:rotate-90"
              )}
            />
          </button>
        ) : (
          <div className="flex items-center gap-2">{heading}</div>
        )}
        {action ? (
          <div className="flex items-center gap-2">{action}</div>
        ) : null}
      </div>
      {description ? (
        <p className="text-muted-foreground text-sm">{description}</p>
      ) : null}
      <div hidden={!expanded} id={contentId}>
        {children}
      </div>
    </section>
  );
}
