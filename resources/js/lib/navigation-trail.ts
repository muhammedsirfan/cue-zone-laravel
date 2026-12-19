import { router } from "@inertiajs/react";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { panelRoutes } from "@/config/panels";

export type TrailEntry = { url: string; path: string };
export type PageMeta = { title: string; crumbs: XBreadcrumbItem[] };

const TRAIL_KEY = "x:trail";
const META_KEY = "x:trail-meta";
const MAX_ENTRIES = 20;
const MAX_META = 50;

let resetPending = false;
let started = false;
let pendingMethod: string | undefined;

function readJson<T>(key: string, fallback: T): T {
  try {
    const raw = sessionStorage.getItem(key);

    return raw ? (JSON.parse(raw) as T) : fallback;
  } catch {
    return fallback;
  }
}

function writeJson(key: string, value: unknown): boolean {
  try {
    sessionStorage.setItem(key, JSON.stringify(value));

    return true;
  } catch {
    return false;
  }
}

export function pathOf(url: string): string {
  return new URL(url, "http://localhost").pathname;
}

export function readTrail(): TrailEntry[] {
  const trail = readJson<TrailEntry[]>(TRAIL_KEY, []);

  return Array.isArray(trail) ? trail : [];
}

function readMetaMap(): Record<string, PageMeta> {
  return readJson<Record<string, PageMeta>>(META_KEY, {});
}

export function readPageMeta(path: string): PageMeta | undefined {
  return readMetaMap()[path];
}

export function setPageMeta(path: string, meta: PageMeta): void {
  const { [path]: _replaced, ...rest } = readMetaMap();
  const entries = Object.entries({ ...rest, [path]: meta });

  writeJson(META_KEY, Object.fromEntries(entries.slice(-MAX_META)));
}

export function resetTrail(): void {
  resetPending = true;
}

/** Drops a pending reset whose visit never happened (a guard kept the user). */
export function cancelTrailReset(): void {
  resetPending = false;
}

function hrefPath(item: XBreadcrumbItem): string | undefined {
  const href = typeof item.href === "string" ? item.href : item.href?.url;

  return href ? pathOf(href) : undefined;
}

function isDashboard(path: string): boolean {
  return Object.values(panelRoutes).some(
    (routes) => routes.dashboard().url === path
  );
}

function applyVisit(
  stored: TrailEntry[],
  url: string,
  reset: boolean,
  method = "get"
): TrailEntry[] {
  const path = pathOf(url);

  if (isDashboard(path)) {
    return [];
  }

  let trail = reset ? [] : [...stored];
  const existing = trail.findIndex((entry) => entry.path === path);

  if (existing !== -1) {
    trail = trail.slice(0, existing + 1);
    trail[existing] = { path, url };

    return trail.slice(-MAX_ENTRIES);
  }

  const [first] = trail;
  const top = trail.at(-1);
  const isDeclaredAncestor = (
    readPageMeta(first?.path ?? "")?.crumbs ?? []
  ).some((crumb) => hrefPath(crumb) === path);

  if ((top && !readPageMeta(top.path)) || isDeclaredAncestor) {
    trail = [];
  }

  // A create POST redirects to the edit page; replace the create crumb
  // instead of pushing a drill-down step onto it.
  if (top && method.toLowerCase() !== "get" && top.path.endsWith("/create")) {
    trail = trail.slice(0, -1);
  }

  trail.push({ path, url });

  return trail.slice(-MAX_ENTRIES);
}

/** The trail as it will be once `url` is recorded, without writing it. */
export function projectTrail(url: string): TrailEntry[] {
  return applyVisit(readTrail(), url, resetPending, pendingMethod);
}

export function recordVisit(url: string, method = "get"): void {
  writeJson(TRAIL_KEY, applyVisit(readTrail(), url, resetPending, method));
  resetPending = false;
}

export function previousEntry(): TrailEntry | undefined {
  return readTrail().at(-2);
}

export function crumbsFromTrail(
  trail: TrailEntry[],
  currentTitle: string
): XBreadcrumbItem[] | null {
  if (trail.length < 2) {
    return null;
  }

  const crumbs: XBreadcrumbItem[] = [
    ...(readPageMeta(trail[0].path)?.crumbs ?? []),
  ];

  for (const entry of trail.slice(0, -1)) {
    const meta = readPageMeta(entry.path);

    if (meta) {
      crumbs.push({ href: entry.url, label: meta.title });
    }
  }

  crumbs.push({ label: currentTitle });

  return crumbs;
}

export function trailCrumbs(
  currentPath: string,
  currentTitle: string
): XBreadcrumbItem[] | null {
  const trail = readTrail();

  return trail.at(-1)?.path === currentPath
    ? crumbsFromTrail(trail, currentTitle)
    : null;
}

/** `onClick` for links that jump: a click that opens a new tab keeps the trail. */
export function resetTrailOnPlainClick(event: {
  altKey: boolean;
  button: number;
  ctrlKey: boolean;
  metaKey: boolean;
  shiftKey: boolean;
}): void {
  if (
    event.button !== 0 ||
    event.metaKey ||
    event.ctrlKey ||
    event.shiftKey ||
    event.altKey
  ) {
    return;
  }

  resetTrail();
}

/** Idempotent; call once in the browser at boot. */
export function startNavigationTrail(): void {
  if (started || typeof window === "undefined") {
    return;
  }

  started = true;

  const navigation = performance.getEntriesByType("navigation")[0] as
    | PerformanceNavigationTiming
    | undefined;

  if (navigation?.type === "navigate") {
    writeJson(TRAIL_KEY, []);
  }

  // The visit method arrives on "start"; clear it once consumed so a later
  // client-side GET is not mistaken for the write that just landed.
  router.on("start", (event) => {
    pendingMethod = event.detail.visit.method;
  });
  router.on("navigate", (event) => {
    recordVisit(event.detail.page.url, pendingMethod);
    pendingMethod = undefined;
  });
  router.on("success", (event) =>
    recordVisit(event.detail.page.url, pendingMethod)
  );
  recordVisit(window.location.pathname + window.location.search);
}
