import { Link } from "@inertiajs/react";
import { cn } from "cn";
import { BadgeCheck, CircleAlert, type LucideIcon } from "lucide-react";
import { createContext, type ReactNode, useContext } from "react";
import { useT } from "@/lib/i18n";

type FactTone = "default" | "warning" | "danger";

type XFactProps = {
  /** Omit it when the value or its visible label already names the fact. */
  icon?: LucideIcon;
  value: ReactNode;
  /** Always required: it is the accessible name when the caption is hidden. */
  label: string;
  /** Short qualifier when the value is ambiguous on its own, such as "Contact person". */
  caption?: string;
  /** Internal paths use Inertia; `tel:`, `mailto:` and `http(s):` use a plain anchor. */
  href?: string;
  /** `null` and `undefined` say nothing about verification, so no marker. */
  verified?: boolean | null;
  tone?: FactTone;
  /** An empty value drops the whole fact instead of showing a filler. */
  hideWhenEmpty?: boolean;
  /** Stacked layout shows the label as a visible caption. */
  showLabel?: boolean;
  className?: string;
};

const TONE_CLASSES: Record<FactTone, string> = {
  danger: "text-destructive",
  default: "",
  warning: "text-warning",
};

const EXTERNAL_HREF = /^(tel:|mailto:|https?:)/iu;
const WEB_HREF = /^https?:/iu;

/** Set by `XFactGrid` so its facts stack with a visible label. */
const StackedContext = createContext(false);

function isEmpty(value: ReactNode): boolean {
  return value === null || value === undefined || value === "";
}

function FactValue({ href, children }: { href?: string; children: ReactNode }) {
  if (!href) {
    return <span className="min-w-0 break-words">{children}</span>;
  }

  if (EXTERNAL_HREF.test(href)) {
    const opensTab = WEB_HREF.test(href);

    return (
      <a
        className="min-w-0 break-words underline-offset-2 hover:underline"
        href={href}
        rel={opensTab ? "noopener noreferrer" : undefined}
        target={opensTab ? "_blank" : undefined}
      >
        {children}
      </a>
    );
  }

  return (
    <Link
      className="min-w-0 break-words underline-offset-2 hover:underline"
      href={href}
    >
      {children}
    </Link>
  );
}

/**
 * One icon-led fact: the icon names the kind, the value carries the weight.
 * The label is never dropped, only moved to sr-only text and a tooltip when
 * the layout leaves no room for it.
 */
export function XFact({
  icon: Icon,
  value,
  label,
  caption,
  href,
  verified,
  tone = "default",
  hideWhenEmpty = true,
  showLabel,
  className,
}: XFactProps) {
  const t = useT();
  const stacked = useContext(StackedContext);
  const labelled = showLabel ?? stacked;

  if (hideWhenEmpty && isEmpty(value)) {
    return null;
  }

  return (
    <div
      className={cn(
        "min-w-0 text-sm",
        labelled ? "flex flex-col gap-0.5" : "inline-flex items-center",
        className
      )}
      title={labelled ? undefined : label}
    >
      {labelled ? (
        <span className="text-muted-foreground text-xs">{label}</span>
      ) : null}
      <span
        className={cn(
          "inline-flex min-w-0 items-center gap-1.5",
          TONE_CLASSES[tone]
        )}
      >
        {Icon ? (
          <Icon
            aria-hidden
            className={cn(
              "size-4 shrink-0",
              tone === "default" ? "text-muted-foreground" : "text-current"
            )}
          />
        ) : null}
        {labelled ? null : <span className="sr-only">{label}: </span>}
        <FactValue href={href}>{value}</FactValue>
        {caption ? (
          <span className="text-muted-foreground text-xs">{caption}</span>
        ) : null}
        {verified === true ? (
          <>
            <BadgeCheck aria-hidden className="text-success size-4 shrink-0" />
            <span className="sr-only">{t("ui.records.verified")}</span>
          </>
        ) : null}
        {verified === false ? (
          <>
            <CircleAlert aria-hidden className="text-warning size-4 shrink-0" />
            <span className="sr-only">{t("ui.records.not_verified")}</span>
          </>
        ) : null}
      </span>
    </div>
  );
}

/** Facts on a wrapping meta line, separated by gap alone. */
export function XFactList({
  children,
  className,
}: {
  children: ReactNode;
  className?: string;
}) {
  return (
    <div
      className={cn(
        "flex flex-wrap items-center gap-x-4 gap-y-1 empty:hidden",
        className
      )}
    >
      {children}
    </div>
  );
}

const COLUMN_CLASSES = {
  1: "",
  2: "md:grid-cols-2",
  3: "md:grid-cols-2 lg:grid-cols-3",
  4: "md:grid-cols-2 lg:grid-cols-4",
} as const;

/** Stacked facts in a grid: one column on a phone, two from `md`, `columns` from `lg`. */
export function XFactGrid({
  children,
  columns = 3,
  className,
}: {
  children: ReactNode;
  columns?: keyof typeof COLUMN_CLASSES;
  className?: string;
}) {
  return (
    <StackedContext.Provider value>
      <div
        className={cn(
          "grid grid-cols-1 gap-x-6 gap-y-4 empty:hidden",
          COLUMN_CLASSES[columns],
          className
        )}
      >
        {children}
      </div>
    </StackedContext.Provider>
  );
}
