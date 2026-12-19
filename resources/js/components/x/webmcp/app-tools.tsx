import { router } from "@inertiajs/react";
import { useMemo } from "react";
import { useAppTool } from "@/hooks/use-app-tool";
import { useNavItems } from "@/hooks/use-nav-items";
import { hrefToUrl } from "@/lib/webmcp";
import type { NavItem } from "@/types/navigation";

type Destination = { title: string; group: string | null; url: string };

function flatten(items: NavItem[], group: string | null = null): Destination[] {
  return items.flatMap((item) => {
    const itemGroup = item.group ?? group;

    return [
      { group: itemGroup, title: item.title, url: hrefToUrl(item.href) },
      ...flatten(item.children ?? [], itemGroup),
    ];
  });
}

const navigateSchema = {
  properties: {
    url: {
      description: "A url returned by app_list_destinations.",
      type: "string",
    },
  },
  required: ["url"],
  type: "object",
};

/**
 * App-wide WebMCP tools. Destinations come from `useNavItems()`, so an agent can
 * reach exactly what the sidebar offers this user and nothing else.
 */
export function AppTools() {
  const navItems = useNavItems();
  const destinations = useMemo(() => flatten(navItems), [navItems]);

  useAppTool({
    annotations: { readOnlyHint: true },
    description:
      "List the pages the signed-in user can open in this app, with their urls.",
    execute: () => destinations,
    name: "app_list_destinations",
    permission: "authenticated",
  });

  useAppTool<{ url: string }>({
    annotations: { readOnlyHint: true },
    description:
      "Open a page in this app. Only urls from app_list_destinations are accepted.",
    execute: ({ url }) => {
      if (!destinations.some((destination) => destination.url === url)) {
        throw new Error(
          `Unknown destination "${url}". Call app_list_destinations first.`
        );
      }

      return new Promise<string>((resolve, reject) => {
        // `onFinish` also fires on cancel and network failure; a settled
        // promise ignores the reject after a success.
        router.visit(url, {
          onFinish: () => reject(new Error(`Could not open ${url}.`)),
          onSuccess: () => resolve(`Opened ${url}.`),
        });
      });
    },
    inputSchema: navigateSchema,
    name: "app_navigate",
    permission: "authenticated",
  });

  return null;
}
