import { router, usePage } from "@inertiajs/react";
import { cn } from "cn";
import {
  type ReactNode,
  useEffect,
  useLayoutEffect,
  useRef,
  useState,
} from "react";
import { Button } from "@/components/shadcn/ui/button";
import { useT } from "@/lib/i18n";

/** A list the server sends a page at a time (`PagedActivity`): the rows loaded so far and the full count. */
export type XPaged<T> = { data: T[]; total: number };

type XLoadMoreProps = {
  /** Path of the paged prop, for example `audits` or `summaries.payments.items`. */
  prop: string;
  shown: number;
  total: number;
  /** Inside an `XScrollBox`: the next page loads by itself when the footer scrolls into view; the button stays as the fallback. */
  inBox?: boolean;
};

/** A fixed-height, scrolling box for a paged list, so loading more never grows the page. */
export function XScrollBox({
  children,
  className,
  label,
}: {
  children: ReactNode;
  className?: string;
  /** Names the region for keyboard and screen reader users, who can focus it to scroll; defaults to "Activity". */
  label?: string;
}) {
  const t = useT();

  return (
    <section
      aria-label={label ?? t("ui.activity.label")}
      className={cn(
        "focus-visible:ring-ring/50 max-h-96 overflow-y-auto rounded-sm pe-2 outline-none focus-visible:ring-[3px] md:max-h-112",
        className
      )}
      data-slot="x-scroll-box"
      // biome-ignore lint/a11y/noNoninteractiveTabindex: a scrollable region must take focus so the keyboard can scroll it
      tabIndex={0}
    >
      {children}
    </section>
  );
}

/**
 * The footer of a paged list: "Showing N of M" and a button that asks the server for the next page, which
 * Inertia appends to the rows already held. The caption stays once everything is shown, so the row keeps its height.
 */
export function XLoadMore({
  prop,
  shown,
  total,
  inBox = false,
}: XLoadMoreProps) {
  const t = useT();
  const [loading, setLoading] = useState(false);
  const loadingRef = useRef<boolean>(false);
  const footerRef = useRef<HTMLDivElement>(null);
  const shownRef = useRef(shown);
  const meta = usePage().scrollProps?.[prop];
  const nextPage = meta?.nextPage ?? null;
  const pageName = meta?.pageName ?? "";

  const loadMore = () => {
    if (loadingRef.current) {
      return;
    }

    loadingRef.current = true;
    setLoading(true);
    router.reload({
      data: { [pageName]: nextPage },
      onFinish: () => {
        loadingRef.current = false;
        setLoading(false);
      },
      only: [prop],
      preserveUrl: true,
    });
  };

  // A reset (a reload that drops the pages held) shrinks the list: go back to the top, or the clamped footer would
  // still be in view and the observer would fetch page 2 at once.
  useLayoutEffect(() => {
    if (shown < shownRef.current) {
      footerRef.current
        ?.closest("[data-slot=x-scroll-box]")
        ?.scrollTo({ top: 0 });
    }

    shownRef.current = shown;
  }, [shown]);

  // A new observer reports the footer at once, so a box the rows do not fill keeps loading until they do; a failed
  // request leaves `nextPage` as it was and so does not retry by itself.
  // biome-ignore lint/correctness/useExhaustiveDependencies: the observer is rebuilt per next page, and `loadMore` only reads refs and that page.
  useEffect(() => {
    const footer = footerRef.current;

    if (!inBox || nextPage === null || !footer) {
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          loadMore();
        }
      },
      { root: footer.closest("[data-slot=x-scroll-box]") }
    );

    observer.observe(footer);

    return () => observer.disconnect();
  }, [inBox, nextPage]);

  if (nextPage === null && (meta?.currentPage ?? 1) === 1) {
    return null;
  }

  return (
    <div
      className="text-muted-foreground mt-4 flex min-h-7 flex-wrap items-center justify-between gap-x-3 gap-y-2 text-xs"
      ref={footerRef}
    >
      <span>{t("ui.activity.showing", { shown, total })}</span>
      {nextPage === null ? null : (
        <Button
          aria-busy={loading}
          disabled={loading}
          onClick={loadMore}
          size="sm"
          variant="outline"
        >
          {t("ui.activity.load_more")}
        </Button>
      )}
    </div>
  );
}
