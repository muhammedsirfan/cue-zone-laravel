import type { Panel } from "@/lib/permissions";
import { readPref, writePref } from "@/lib/table-prefs";

export type RecentItem = {
  url: string;
  title: string;
  kind: "page" | "record";
  at: number;
};

export type RecentScope = { panel: Panel; userId: number };

const RECENT_PREFIX = "x:recent:";
const MAX_RECENTS = 8;
// Any other query string is a filter, sort or page: not a place worth returning to.
const KEPT_PARAMS = new Set(["section", "view"]);
const RECORD_PATH = /(\/edit|\/[0-9a-f]{8}-[0-9a-f-]{27})$/iu;

export const NO_RECENTS: RecentItem[] = [];

export function recentKey({ panel, userId }: RecentScope): string {
  return `${RECENT_PREFIX}${userId}:${panel}`;
}

export function isRecentList(value: unknown): value is RecentItem[] {
  return (
    Array.isArray(value) &&
    value.every(
      (item) =>
        typeof item?.url === "string" &&
        typeof item.title === "string" &&
        typeof item.at === "number" &&
        (item.kind === "page" || item.kind === "record")
    )
  );
}

export function kindOfPath(path: string): RecentItem["kind"] {
  return RECORD_PATH.test(path) ? "record" : "page";
}

export function readRecents(scope: RecentScope): RecentItem[] {
  return readPref(recentKey(scope), NO_RECENTS, isRecentList);
}

export function recordRecent(
  scope: RecentScope,
  item: Omit<RecentItem, "at">
): void {
  const { pathname, searchParams } = new URL(item.url, "http://localhost");

  if ([...searchParams.keys()].some((name) => !KEPT_PARAMS.has(name))) {
    return;
  }

  const others = readRecents(scope).filter(
    (recent) => new URL(recent.url, "http://localhost").pathname !== pathname
  );

  writePref(
    recentKey(scope),
    [{ ...item, at: Date.now() }, ...others].slice(0, MAX_RECENTS)
  );
}

/** Logout calls this so the next person on a shared device inherits nothing. */
export function clearRecents(): void {
  for (const key of Object.keys(localStorage)) {
    if (key.startsWith(RECENT_PREFIX)) {
      localStorage.removeItem(key);
    }
  }
}
