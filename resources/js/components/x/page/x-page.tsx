import { Head, Link, usePage } from "@inertiajs/react";
import { cn } from "cn";
import { ArrowLeft } from "lucide-react";
import { motion, useReducedMotion } from "motion/react";
import { type ReactNode, useEffect, useMemo, useRef, useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import { useIsMobile } from "@/hooks/use-mobile";
import { useNavigationTrail } from "@/hooks/use-navigation-trail";
import { useRecordRecent } from "@/hooks/use-recent-items";
import { useT } from "@/lib/i18n";
import { pathOf, setPageMeta } from "@/lib/navigation-trail";
import type { RecentItem } from "@/lib/recent-items";
import { type XBreadcrumbItem, XBreadcrumbs } from "./x-breadcrumbs";
import { type XPageHeading, XPageSlotsContext } from "./x-page-context";

type XPageProps = {
  actions?: ReactNode;
  /**
   * Where the back button goes. Defaults to the nearest breadcrumb above this
   * page; `false` hides it (a top-level list has nowhere to go back to).
   */
  back?: string | false;
  breadcrumbs?: XBreadcrumbItem[];
  /** Badges beside the title — a status, a kind. */
  badges?: ReactNode;
  children: ReactNode;
  description?: ReactNode;
  heading?: string;
  /** An entity icon in a muted tile, or an avatar node, before the title. */
  icon?: ReactNode;
  /** Quick facts under the title, below `description` when both are given. */
  meta?: ReactNode;
  /** What the ⌘K palette files this page under; inferred from the URL when omitted. */
  recentKind?: RecentItem["kind"];
  title?: string;
};

const COMPACT_SCROLL_OFFSET = 64;

function hrefOf(item: XBreadcrumbItem | undefined): string | undefined {
  if (!item?.href) {
    return;
  }

  return typeof item.href === "string" ? item.href : item.href.url;
}

/** The nearest page above this one in the trail, if the trail names one. */
export function parentHref(
  breadcrumbs: XBreadcrumbItem[] | undefined
): string | undefined {
  const above = (breadcrumbs ?? []).slice(0, -1);

  return hrefOf(above.findLast((item) => hrefOf(item) !== undefined));
}

export function resolveBackHref(
  back: string | false | undefined,
  breadcrumbs: XBreadcrumbItem[] | undefined,
  previousUrl?: string
): string | undefined {
  return back === false
    ? undefined
    : (back ?? previousUrl ?? parentHref(breadcrumbs));
}

function declaredCrumbs(
  breadcrumbs: XBreadcrumbItem[] | undefined
): XBreadcrumbItem[] {
  return (breadcrumbs ?? []).slice(0, -1).map((item) => ({
    href: hrefOf(item),
    label: item.label,
  }));
}

/**
 * Every page's shell: breadcrumbs, then one sticky header — back button on
 * the left, the title, and the page's actions top right — then the body, full
 * width.
 *
 * The header is the same on every page so nothing moves between them: a
 * list's Create, a form's Save and a record's Edit all sit in the same place,
 * and stay in view however long the page is. A form or table that *is* the
 * page portals its buttons (and, when the page gave none, its title) into the
 * header through `XPageSlotsContext`.
 */
export function XPage({
  back,
  badges,
  breadcrumbs,
  children,
  title,
  heading,
  description,
  actions,
  icon,
  meta,
  recentKind,
}: XPageProps) {
  const [actionsSlot, setActionsSlot] = useState<HTMLElement | null>(null);
  const [lent, setLent] = useState<XPageHeading | null>(null);
  const t = useT();
  const prefersReduced = useReducedMotion();
  const isMobile = useIsMobile(768);
  const [scrolled, setScrolled] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);
  const isCompact = isMobile && scrolled;

  const pageTitle =
    heading ??
    title ??
    lent?.title ??
    breadcrumbs?.[breadcrumbs.length - 1]?.label;
  const pageDescription = description ?? lent?.description;
  const { url } = usePage();
  const path = pathOf(url);
  const { previous } = useNavigationTrail(url, pageTitle ?? "");
  const backHref = resolveBackHref(back, breadcrumbs, previous?.url);
  const serialisedCrumbs = JSON.stringify(declaredCrumbs(breadcrumbs));
  const documentTitle = title || heading || pageTitle;

  useRecordRecent(pageTitle, url, recentKind);

  useEffect(() => {
    setPageMeta(path, {
      crumbs: JSON.parse(serialisedCrumbs) as XBreadcrumbItem[],
      title: pageTitle ?? "",
    });
  }, [path, pageTitle, serialisedCrumbs]);

  useEffect(() => {
    if (!isMobile) {
      setScrolled(false);

      return;
    }

    /**
     * Listens on the document in the capture phase, because scroll does not
     * bubble and computed overflow cannot tell which ancestor really scrolls.
     */
    const onScroll = (event: Event) => {
      const scroller =
        event.target instanceof Element
          ? event.target
          : document.scrollingElement;

      if (scroller?.contains(rootRef.current)) {
        setScrolled(scroller.scrollTop > COMPACT_SCROLL_OFFSET);
      }
    };
    document.addEventListener("scroll", onScroll, {
      capture: true,
      passive: true,
    });

    return () =>
      document.removeEventListener("scroll", onScroll, { capture: true });
  }, [isMobile]);

  const slots = useMemo(
    () => ({
      actions: actionsSlot,
      setHeading: setLent,
      takesHeading: !(heading || title),
    }),
    [actionsSlot, heading, title]
  );

  return (
    <XPageSlotsContext.Provider value={slots}>
      <Head title={documentTitle} />

      <motion.div
        animate={{ opacity: 1, y: 0 }}
        className="mx-auto w-full space-y-6 p-5"
        initial={prefersReduced ? false : { opacity: 0, y: 8 }}
        ref={rootRef}
        transition={{ duration: 0.25, ease: "easeOut" }}
      >
        <div className="hidden empty:hidden md:block">
          <XBreadcrumbs currentTitle={pageTitle} items={breadcrumbs} />
        </div>

        <header
          className="bg-background md:bg-background/95 md:supports-[backdrop-filter]:bg-background/80 sticky top-0 z-30 -mx-5 flex min-h-14 flex-wrap items-center gap-x-3 gap-y-2 border-b px-5 py-2.5 md:backdrop-blur"
          data-compact={isCompact}
          data-slot="page-header"
        >
          {backHref ? (
            <Button
              aria-label={t("ui.shell.back")}
              nativeButton={false}
              render={<Link href={backHref} prefetch />}
              size="icon"
              variant="outline"
            >
              <ArrowLeft className="rtl:rotate-180" />
            </Button>
          ) : null}
          {icon ? (
            // Phones skip the tile: the title needs the width more than the icon does.
            <div
              className="bg-muted text-muted-foreground hidden size-10 shrink-0 items-center justify-center overflow-hidden rounded-lg md:flex [&_svg]:size-5"
              data-slot="page-icon"
            >
              {icon}
            </div>
          ) : null}
          <div className="min-w-0 flex-[1_1_8rem]">
            <div className={cn("md:hidden", isCompact && "hidden")}>
              <XBreadcrumbs
                compact
                currentTitle={pageTitle}
                items={breadcrumbs}
              />
            </div>
            {pageTitle ? (
              <div className="flex min-w-0 flex-wrap items-center gap-2">
                <h1
                  className={cn(
                    "text-foreground truncate font-semibold tracking-tight",
                    isCompact ? "text-base" : "text-2xl"
                  )}
                  dir="auto"
                  title={pageTitle}
                >
                  {pageTitle}
                </h1>
                {badges ? (
                  <div className="flex flex-wrap items-center gap-1.5">
                    {badges}
                  </div>
                ) : null}
              </div>
            ) : null}
            {pageDescription ? (
              <div className="text-muted-foreground truncate text-sm">
                {pageDescription}
              </div>
            ) : null}
            {meta && !isCompact ? (
              <div className="mt-1 min-w-0">{meta}</div>
            ) : null}
          </div>
          <div className="ms-auto flex max-w-full flex-wrap items-center justify-end gap-2">
            {actions}
            <div
              className="flex flex-wrap items-center justify-end gap-2 empty:hidden"
              ref={setActionsSlot}
            />
          </div>
        </header>

        {children}
      </motion.div>
    </XPageSlotsContext.Provider>
  );
}
