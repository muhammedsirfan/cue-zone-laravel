"use client";

import { cn } from "cn";
import { motion, useReducedMotion } from "motion/react";
import * as React from "react";
import { Tabs, TabsList, TabsTrigger } from "@/components/shadcn/ui/tabs";

export type DataTableTabItem = {
  /** Text shown on the tab. */
  label: string;
  /** Optional leading icon. */
  icon?: React.ReactNode;
  /** Optional count badge rendered after the label. */
  count?: number;
};

type DataTableTabsProps = {
  tabs: DataTableTabItem[];
  /** Value (index as string) of the active tab. */
  value: string;
  onValueChange: (value: string) => void;
  className?: string;
};

/**
 * A horizontally scrolling strip fades out at whichever edge still has content
 * beyond it, so an overflowing row never ends in a hard cut-off.
 */
export function useEdgeFade<T extends HTMLElement>() {
  const ref = React.useRef<T>(null);
  const [fade, setFade] = React.useState({ end: false, start: false });
  const [rtl, setRtl] = React.useState(false);

  React.useEffect(() => {
    const scroller = ref.current;
    if (!scroller) {
      return;
    }

    // RTL scrollLeft is 0 at the start and negative toward the end, so the
    // travelled distance — which decides both fades — is the magnitude.
    const update = () => {
      const offset = Math.abs(scroller.scrollLeft);
      const next = {
        end: offset < scroller.scrollWidth - scroller.clientWidth - 1,
        start: offset > 0,
      };
      setFade((previous) =>
        previous.start === next.start && previous.end === next.end
          ? previous
          : next
      );
    };

    // Read from the computed style rather than the shared prop so the hook
    // stays self-contained; `<html dir>` changes come with a full reload.
    setRtl(getComputedStyle(scroller).direction === "rtl");
    update();
    scroller.addEventListener("scroll", update, { passive: true });
    const observer =
      typeof ResizeObserver === "undefined"
        ? undefined
        : new ResizeObserver(update);
    observer?.observe(scroller);
    if (scroller.firstElementChild) {
      observer?.observe(scroller.firstElementChild);
    }

    return () => {
      scroller.removeEventListener("scroll", update);
      observer?.disconnect();
    };
  }, []);

  // `to left` puts the first stop on the right edge, which is where a strip
  // starts in RTL.
  const maskImage =
    fade.start || fade.end
      ? `linear-gradient(to ${rtl ? "left" : "right"}, ${fade.start ? "transparent, #000 1.5rem" : "#000, #000"}, ${fade.end ? "#000 calc(100% - 1.5rem), transparent" : "#000, #000"})`
      : undefined;

  return { ref, style: { maskImage, WebkitMaskImage: maskImage } };
}

/**
 * A segmented tab bar used as a table header to switch between preset filters
 * (e.g. All / Active / Inactive). Purely presentational: the parent owns which
 * filter each tab applies and which one is active.
 */
export function DataTableTabs({
  tabs,
  value,
  onValueChange,
  className,
}: DataTableTabsProps) {
  const prefersReduced = useReducedMotion();
  const pillId = React.useId();
  const { ref: scrollerRef, style: fadeStyle } = useEdgeFade<HTMLDivElement>();

  // biome-ignore lint/correctness/useExhaustiveDependencies: re-run when the active tab changes
  React.useEffect(() => {
    scrollerRef.current
      ?.querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
      ?.scrollIntoView({ block: "nearest", inline: "nearest" });
  }, [value]);

  return (
    <div
      className={cn(
        "max-w-full scrollbar-none overflow-x-auto overflow-y-hidden",
        className
      )}
      ref={scrollerRef}
      style={fadeStyle}
    >
      <Tabs
        className="w-fit"
        onValueChange={(next) => onValueChange(String(next))}
        value={value}
      >
        {/* h-auto: a 44px touch tab inside the fixed h-8 list overflowed it, and the strip scrolled vertically. */}
        <TabsList className="h-auto group-data-horizontal/tabs:h-auto">
          {tabs.map((tab, index) => {
            const isActive = value === String(index);

            return (
              <TabsTrigger
                // Neutralise the built-in active background so the sliding pill
                // below is the only highlight (and can animate between tabs).
                // flex-none: the registry's flex-1 squeezes a long label into an
                // even share of the row, overlapping its neighbour instead of
                // scrolling.
                className="flex-none data-active:bg-transparent dark:data-active:border-transparent dark:data-active:bg-transparent pointer-coarse:min-h-11"
                key={tab.label}
                value={String(index)}
              >
                {isActive && (
                  <motion.span
                    className="bg-background dark:bg-input/30 absolute inset-0 rounded-md shadow-sm"
                    layoutId={`datatable-tab-pill-${pillId}`}
                    transition={
                      prefersReduced
                        ? { duration: 0 }
                        : { damping: 40, stiffness: 500, type: "spring" }
                    }
                  />
                )}
                <span className="relative z-10 inline-flex items-center gap-1.5">
                  {tab.icon}
                  {tab.label}
                  {typeof tab.count === "number" && (
                    <span className="bg-muted-foreground/15 text-muted-foreground ms-1 rounded-full px-1.5 py-0.5 text-[10px] font-medium tabular-nums">
                      {tab.count}
                    </span>
                  )}
                </span>
              </TabsTrigger>
            );
          })}
        </TabsList>
      </Tabs>
    </div>
  );
}
