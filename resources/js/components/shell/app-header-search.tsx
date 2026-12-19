import { router } from "@inertiajs/react";
import { Command, FileText, LayoutPanelTop, Plus, Search } from "lucide-react";
import React, { useState } from "react";
import { useHotkeys } from "react-hotkeys-hook";
import { Button } from "@/components/shadcn/ui/button";
import {
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
  Command as CommandRoot,
  CommandSeparator,
} from "@/components/shadcn/ui/command";
import { Kbd, KbdGroup } from "@/components/shadcn/ui/kbd";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import { useAbility } from "@/hooks/use-ability";
import { useNavItems } from "@/hooks/use-nav-items";
import { useRecentItems } from "@/hooks/use-recent-items";
import {
  MIN_RECORD_SEARCH_LENGTH,
  useRecordSearch,
} from "@/hooks/use-record-search";
import { useT } from "@/lib/i18n";
import { resetTrail } from "@/lib/navigation-trail";
import { Action } from "@/lib/permissions";
import type { NavItem } from "@/types/navigation";

type Section = {
  heading?: string;
  items: {
    href: NavItem["href"];
    icon: React.ReactNode;
    key: string;
    title: string;
    value?: string;
  }[];
  key: string;
};

export default function AppHeaderSearch() {
  const t = useT();
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const { groups: recordGroups, loading } = useRecordSearch(query);
  // Same permission-filtered list the sidebar renders, so the palette can never
  // offer a destination the sidebar hides.
  const mainNavItems = useNavItems();
  const normalizedQuery = query.trim().toLowerCase();
  const isSearching = normalizedQuery.length >= MIN_RECORD_SEARCH_LENGTH;

  const recents = useRecentItems();
  const { can } = useAbility();
  const matches = (title: string) =>
    title.toLowerCase().includes(normalizedQuery);

  const flattenedItems = mainNavItems.flatMap((item) =>
    item.children
      ? item.children.map((child) => ({
          ...child,
          group: item.group,
          permission: child.permission ?? item.permission,
        }))
      : [item]
  );
  const navGroups = Object.entries(
    Object.groupBy(
      flattenedItems.filter((item) => matches(item.title)),
      (item) => item.group || ""
    )
  );
  const sections: Section[] = [
    {
      heading: t("ui.search.recent"),
      items: recents
        .filter((recent) => matches(recent.title))
        .map((recent) => ({
          href: recent.url,
          icon: recent.kind === "record" ? <FileText /> : <LayoutPanelTop />,
          key: recent.url,
          title: recent.title,
          value: `recent:${recent.url}`,
        })),
      key: "recent",
    },
    {
      heading: t("ui.search.create"),
      items: flattenedItems
        .flatMap(({ create, createLabel, permission, title }) =>
          create && permission && can(Action.Create, permission)
            ? [
                {
                  create,
                  title: t("ui.search.new", { title: createLabel ?? title }),
                },
              ]
            : []
        )
        .filter(({ title }) => matches(title))
        .map(({ create, title }) => ({
          href: create,
          icon: <Plus />,
          key: `create:${title}`,
          title,
          value: `create:${title}`,
        })),
      key: "create",
    },
    ...navGroups.map(([group, items]) => ({
      heading: group || undefined,
      items: (items ?? []).map((item) => ({
        href: item.href,
        icon: item.icon ? React.createElement(item.icon) : null,
        key: item.title,
        title: item.title,
      })),
      key: `nav:${group}`,
    })),
  ].filter((section) => section.items.length > 0);

  const close = () => {
    setOpen(false);
    setQuery("");
  };

  useHotkeys("mod+k", (e) => {
    e.preventDefault();
    if (open) {
      close();
    } else {
      setOpen(true);
    }
  });

  return (
    <div className="lg:flex-1">
      <Button
        className="relative hidden w-full max-w-sm flex-1 ps-2! pe-0.25! lg:flex"
        onClick={() => setOpen(true)}
        variant="outline"
      >
        <Search className="text-muted-foreground h-4 w-4" />
        <p className="text-muted-foreground text-sm">
          {t("ui.search.trigger")}
        </p>
        <KbdGroup className="ms-auto hidden sm:inline-flex">
          <Kbd>
            <Command />
          </Kbd>
          <Kbd>K</Kbd>
        </KbdGroup>
      </Button>

      <div className="block lg:hidden">
        <Button
          aria-label={t("ui.search.open")}
          className="max-sm:size-10"
          onClick={() => setOpen(true)}
          size="icon"
          variant="ghost"
        >
          <Search className="h-5 w-5" />
        </Button>
      </div>

      <CommandDialog
        onOpenChange={(next) => {
          if (next) {
            setOpen(true);
          } else {
            close();
          }
        }}
        open={open}
      >
        <CommandRoot shouldFilter={false}>
          <CommandInput
            onValueChange={setQuery}
            placeholder={t("ui.search.placeholder")}
            value={query}
          />
          <CommandList>
            {loading ? null : (
              <CommandEmpty>{t("ui.search.empty")}</CommandEmpty>
            )}
            {sections.flatMap((section, index) => [
              ...(index > 0
                ? [<CommandSeparator key={`sep-${section.key}`} />]
                : []),
              <CommandGroup heading={section.heading} key={section.key}>
                {section.items.map((item) => (
                  <CommandItem
                    key={item.key}
                    onSelect={() => {
                      close();
                      resetTrail();
                      router.visit(item.href);
                    }}
                    value={item.value}
                  >
                    {item.icon}
                    <span>{item.title}</span>
                  </CommandItem>
                ))}
              </CommandGroup>,
            ])}
            {isSearching ? (
              <div data-slot="record-results">
                {loading ? (
                  <div
                    aria-label={t("ui.search.searching")}
                    className="min-h-24 space-y-1 p-1"
                    role="status"
                  >
                    {[0, 1, 2].map((row) => (
                      <Skeleton className="h-7 w-full" key={row} />
                    ))}
                  </div>
                ) : (
                  recordGroups.map((group) => (
                    <CommandGroup
                      heading={group.label}
                      key={`records:${group.label}`}
                    >
                      {group.items.map((item) => (
                        <CommandItem
                          key={item.url}
                          onSelect={() => {
                            close();
                            resetTrail();
                            router.visit(item.url);
                          }}
                          value={`${group.label}:${item.url}`}
                        >
                          <span>{item.label}</span>
                          {item.description ? (
                            <span className="text-muted-foreground text-xs">
                              {item.description}
                            </span>
                          ) : null}
                        </CommandItem>
                      ))}
                    </CommandGroup>
                  ))
                )}
              </div>
            ) : null}
          </CommandList>
        </CommandRoot>
      </CommandDialog>
    </div>
  );
}
