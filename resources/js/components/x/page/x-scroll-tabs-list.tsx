import { cn } from "cn";
import { type ComponentProps, useEffect } from "react";
import { TabsList } from "@/components/shadcn/ui/tabs";
import { useEdgeFade } from "@/components/vendor/data-table/data-table-tabs";

export type XScrollTabsListProps = ComponentProps<typeof TabsList> & {
  /** Classes merged onto the scrolling wrapper after the defaults. */
  wrapperClassName?: string;
};

/**
 * A tab strip that scrolls sideways without a visible scrollbar.
 */
export function XScrollTabsList({
  className,
  wrapperClassName,
  ...props
}: XScrollTabsListProps) {
  const { ref, style } = useEdgeFade<HTMLDivElement>();

  // Reveal the selected tab whenever it changes or the tabs resize; scroll only the strip, never the page.
  // biome-ignore lint/correctness/useExhaustiveDependencies: the ref is stable
  useEffect(() => {
    const strip = ref.current;
    if (!strip) {
      return;
    }

    const reveal = () => {
      const active = strip.querySelector<HTMLElement>(
        '[role="tab"][aria-selected="true"]'
      );
      if (!active) {
        return;
      }

      const offset =
        active.getBoundingClientRect().left -
        strip.getBoundingClientRect().left;
      strip.scrollTo?.({
        left:
          strip.scrollLeft +
          offset -
          (strip.clientWidth - active.offsetWidth) / 2,
      });
    };

    reveal();
    const selection = new MutationObserver(reveal);
    selection.observe(strip, {
      attributeFilter: ["aria-selected"],
      subtree: true,
    });
    // Web fonts can widen the tabs after mount, which is when the strip starts to overflow.
    const size =
      typeof ResizeObserver === "undefined"
        ? undefined
        : new ResizeObserver(reveal);
    if (strip.firstElementChild) {
      size?.observe(strip.firstElementChild);
    }

    return () => {
      selection.disconnect();
      size?.disconnect();
    };
  }, []);

  return (
    <div
      className={cn(
        "max-w-full scrollbar-none overflow-x-auto overflow-y-hidden",
        wrapperClassName
      )}
      ref={ref}
      style={style}
    >
      <TabsList
        className={cn(
          "h-auto flex-nowrap justify-start group-data-horizontal/tabs:h-auto",
          className
        )}
        {...props}
      />
    </div>
  );
}
