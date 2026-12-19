import { router } from "@inertiajs/react";
import { cn } from "cn";
import { type ComponentProps, type ReactNode, useState } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Tabs, TabsContent, TabsTrigger } from "@/components/shadcn/ui/tabs";
import { XPage } from "./x-page";
import { XScrollTabsList } from "./x-scroll-tabs-list";

export type XRecordTab = {
  value: string;
  label: string;
  icon?: ReactNode;
  /** Omitted renders no badge: a zero is worth saying, an unknown is not. */
  count?: number;
  content: ReactNode;
};

export type XRecordPageProps = Omit<
  ComponentProps<typeof XPage>,
  "children"
> & {
  /** Full width above the rail and tabs, such as who acts next and the money figures. */
  lead?: ReactNode;
  /** Full width below them, for quiet metadata. */
  footer?: ReactNode;
  subtitle?: ReactNode;
  rail?: ReactNode;
  /** On a phone the rail follows the tabs instead of preceding them. */
  railAfterTabs?: boolean;
  tabs: XRecordTab[];
};

function tabFromUrl(tabs: XRecordTab[]): string | undefined {
  if (tabs.length === 0) {
    return;
  }

  const asked = new URLSearchParams(window.location.search).get("section");

  return tabs.some((tab) => tab.value === asked) && asked
    ? asked
    : tabs[0].value;
}

/**
 * A record you work on rather than read: header, an optional rail, and tabs
 * whose open tab lives in the URL.
 *
 * The rail is first in DOM order and moves to the right on `lg`, so a phone
 * shows whose record this is before the tabs.
 */
export function XRecordPage({
  description,
  footer,
  lead,
  rail,
  railAfterTabs = false,
  subtitle,
  tabs,
  ...pageProps
}: XRecordPageProps) {
  const [active, setActive] = useState(() => tabFromUrl(tabs));

  const openTab = (value: string) => {
    setActive(value);

    const url = new URL(window.location.href);
    url.searchParams.set("section", value);

    router.replace({
      preserveScroll: true,
      preserveState: true,
      url: `${url.pathname}${url.search}${url.hash}`,
    });
  };

  return (
    <XPage
      description={description ?? subtitle}
      recentKind="record"
      {...pageProps}
    >
      {lead}
      <div className="flex flex-col gap-6 lg:flex-row">
        {rail ? (
          <aside
            className={cn(
              "min-w-0 lg:order-last lg:w-[340px] lg:shrink-0",
              railAfterTabs && "order-last"
            )}
          >
            {rail}
          </aside>
        ) : null}

        {tabs.length > 0 && active ? (
          <div className="min-w-0 flex-1">
            <Tabs onValueChange={openTab} value={active}>
              <XScrollTabsList>
                {tabs.map((tab) => (
                  <TabsTrigger
                    // flex-none: the registry's flex-1 squeezes a long label
                    // into an even share of the row instead of scrolling.
                    className="flex-none"
                    key={tab.value}
                    value={tab.value}
                  >
                    {tab.icon}
                    {tab.label}
                    {tab.count === undefined ? null : (
                      <Badge variant="secondary">{tab.count}</Badge>
                    )}
                  </TabsTrigger>
                ))}
              </XScrollTabsList>

              {tabs.map((tab) => (
                <TabsContent key={tab.value} value={tab.value}>
                  {tab.content}
                </TabsContent>
              ))}
            </Tabs>
          </div>
        ) : null}
      </div>
      {footer}
    </XPage>
  );
}
