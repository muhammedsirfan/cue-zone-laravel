import type { NavItem } from "@/types/navigation";

const QUERY_OR_HASH = /[?#].*$/u;
const TRAILING_SLASHES = /\/+$/u;

function toPath(url: string): string {
  return url.replace(QUERY_OR_HASH, "").replace(TRAILING_SLASHES, "") || "/";
}

function hrefPath(item: NavItem): string | null {
  const raw = typeof item.href === "object" ? item.href.url : item.href;
  return raw ? toPath(raw) : null;
}

function flatten(items: NavItem[]): NavItem[] {
  return items.flatMap((item) => [item, ...flatten(item.children ?? [])]);
}

function matches(path: string, currentPath: string): boolean {
  return currentPath === path || currentPath.startsWith(`${path}/`);
}

/** The most specific nav item (longest matching path) owning the URL, or null. */
export function findActiveNavItem(
  items: NavItem[],
  currentUrl: string
): NavItem | null {
  const currentPath = toPath(currentUrl);
  let best: NavItem | null = null;
  let bestLength = -1;

  for (const item of flatten(items)) {
    const path = hrefPath(item);
    if (path && matches(path, currentPath) && path.length > bestLength) {
      best = item;
      bestLength = path.length;
    }
  }

  return best;
}

export function isNavItemActive(
  item: NavItem,
  active: NavItem | null
): boolean {
  return active !== null && flatten([item]).includes(active);
}
