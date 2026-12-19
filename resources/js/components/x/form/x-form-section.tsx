import { cn } from "cn";
import { createContext, type ReactNode, useContext } from "react";
import { Separator } from "@/components/shadcn/ui/separator";

/** True inside an `XForm` with `card="sections"`: each section is its own card. */
export const XFormSectionCardsContext = createContext(false);

type XFormSectionProps = {
  title?: string;
  description?: string;
  /** An icon in a tinted tile before the title. */
  icon?: ReactNode;
  /** Draw a separator above the section. Ignored when sections are cards. */
  separated?: boolean;
  /** Class on the section's own field grid. */
  className?: string;
  wrapperClassName?: string;
  children: ReactNode;
};

/**
 * Groups related fields under a heading inside an `XForm`. Spans the full form
 * grid and starts a nested grid of its own, so fields inside it keep the same
 * one/two-column behaviour and `col-span-full` still works.
 */
export function XFormSection({
  title,
  description,
  icon,
  separated = true,
  className,
  wrapperClassName,
  children,
}: XFormSectionProps) {
  const asCard = useContext(XFormSectionCardsContext);

  return (
    <section
      className={cn(
        "col-span-full",
        asCard
          ? "bg-card text-card-foreground dark:ring-foreground/10 space-y-6 rounded-2xl p-5 shadow-[0_1px_3px_rgb(16_24_40/0.05)] md:p-6 dark:ring-1"
          : "space-y-4",
        wrapperClassName
      )}
      data-card={asCard || undefined}
      data-slot="form-section"
    >
      {/* Edge to edge inside a card; outside one --card-spacing is unset, so the margin is 0. */}
      {separated && !asCard && (
        <Separator className="-mx-(--card-spacing) mb-6 data-horizontal:w-auto" />
      )}

      {(title || description) && (
        <div className="flex items-center gap-3">
          {icon && (
            <span
              aria-hidden
              className="flex size-10 shrink-0 items-center justify-center rounded-[10px] bg-(--brand-soft) text-(--brand-ink) [&_svg]:size-5"
            >
              {icon}
            </span>
          )}
          <div className="space-y-1">
            {title && (
              <h3
                className={cn(
                  asCard ? "text-base font-bold" : "text-sm font-medium"
                )}
              >
                {title}
              </h3>
            )}
            {description && (
              <p
                className={cn(
                  "text-muted-foreground",
                  asCard ? "text-sm" : "text-xs"
                )}
              >
                {description}
              </p>
            )}
          </div>
        </div>
      )}

      <div
        className={cn(
          "grid grid-cols-1 md:grid-cols-2",
          asCard ? "gap-x-5 gap-y-5" : "gap-6",
          className
        )}
      >
        {children}
      </div>
    </section>
  );
}
