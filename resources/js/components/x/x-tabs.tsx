import { cn } from "cn";
import { type ComponentProps, createContext, useContext } from "react";
import {
  Tabs,
  TabsContent,
  type TabsList,
  TabsTrigger,
} from "@/components/shadcn/ui/tabs";
import { XScrollTabsList } from "@/components/x/page/x-scroll-tabs-list";

export type XTabsVariant = "line" | "pill";

const XTabsVariantContext = createContext<XTabsVariant>("line");

type XTabsProps = ComponentProps<typeof Tabs> & { variant?: XTabsVariant };

/**
 * The one tab style: `line` for sections of a page, `pill` for views of a
 * table. The list never wraps — it scrolls sideways and fades at an edge that
 * still has tabs beyond it.
 */
export function XTabs({ variant = "line", ...props }: XTabsProps) {
  return (
    <XTabsVariantContext.Provider value={variant}>
      <Tabs {...props} />
    </XTabsVariantContext.Provider>
  );
}

export function XTabsList({
  className,
  ...props
}: ComponentProps<typeof TabsList>) {
  const variant = useContext(XTabsVariantContext);

  return (
    <XScrollTabsList
      className={cn(
        variant === "line" && "h-10 w-max min-w-full justify-start",
        className
      )}
      variant={variant === "line" ? "line" : "default"}
      wrapperClassName={cn(variant === "line" && "border-b")}
      {...props}
    />
  );
}

export function XTabsTrigger({
  className,
  ...props
}: ComponentProps<typeof TabsTrigger>) {
  const variant = useContext(XTabsVariantContext);

  return (
    <TabsTrigger
      className={cn(
        "flex-none px-3 pointer-coarse:min-h-11",
        variant === "line" && "after:bottom-0",
        className
      )}
      {...props}
    />
  );
}

export const XTabsContent = TabsContent;
