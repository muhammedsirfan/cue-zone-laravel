import { router } from "@inertiajs/react";
import { useEffect, useRef } from "react";

type Blocker = {
  armed: boolean;
  home: number;
  pending: boolean;
  onBack: () => void;
  url: string | null;
  href: string | null;
  state: unknown;
  mark: number;
  key: string | null;
};

type Bounce = {
  item: Blocker;
  landsOnSentinel: boolean;
  settle?: (onSentinel: boolean) => void;
};

type Swallow = {
  state: unknown;
  bounce?: Bounce;
  timer?: ReturnType<typeof setTimeout>;
};

const MARK = "__xSentinel";
const BOUNCE_TIMEOUT = 250;
const stack: Blocker[] = [];
let swallow: Swallow | null = null;
let marks = 0;
let installed = false;
let popstateInstalled = false;

function clearSwallow(): void {
  clearTimeout(swallow?.timer);
  swallow = null;
}

function pathOf(url: string): string {
  const { pathname, search } = new URL(url, window.location.origin);
  return pathname + search;
}

function entryKey(): string | null {
  return "navigation" in window && window.navigation
    ? (window.navigation.currentEntry?.key ?? null)
    : null;
}

/**
 * How many entries the current one sits after the sentinel: 0 on it, -1 on
 * the form's own entry below it, positive on in-page hash entries above it.
 * Undefined without the Navigation API.
 */
function sentinelOffset(item: Blocker): number | undefined {
  const navigation = "navigation" in window ? window.navigation : undefined;
  const current = navigation?.currentEntry;
  if (!(navigation && current) || item.key === null) {
    return undefined;
  }
  const sentinel = navigation.entries().find((entry) => entry.key === item.key);
  return sentinel === undefined ? undefined : current.index - sentinel.index;
}

function isOnOrAboveSentinel(item: Blocker, state: unknown): boolean {
  if (item.url !== pathOf(window.location.href)) {
    return false;
  }
  const offset = sentinelOffset(item);
  return offset === undefined
    ? isOwnSentinel(item, state) === true
    : offset >= 0;
}

function hasLeftFormEntries(item: Blocker): boolean {
  const offset = sentinelOffset(item);
  return offset === undefined
    ? item.url !== pathOf(window.location.href)
    : offset < -1;
}

/** Hands the entry the user travelled to over to Inertia, which never saw it. */
function replayPopState(): void {
  window.dispatchEvent(
    new PopStateEvent("popstate", { state: window.history.state })
  );
}

function marked(state: unknown, mark: number): unknown {
  return typeof state === "object" && state !== null
    ? { ...state, [MARK]: mark }
    : state;
}

function unmarked(state: unknown): unknown {
  if (typeof state !== "object" || state === null || !(MARK in state)) {
    return state;
  }
  const copy: Record<string, unknown> = { ...state };
  Reflect.deleteProperty(copy, MARK);
  return copy;
}

/**
 * Inertia rebuilds history.state on scroll saves and drops the mark, so the
 * Navigation API's entry key wins where the browser has one.
 */
function isOwnSentinel(item: Blocker, state: unknown): boolean | undefined {
  const key = entryKey();
  if (key !== null && item.key !== null) {
    return key === item.key;
  }
  if (typeof state === "object" && state !== null && MARK in state) {
    return (state as Record<string, unknown>)[MARK] === item.mark;
  }
  return undefined;
}

function bounceBack(item: Blocker, timed: boolean, steps = 1): void {
  clearSwallow();
  const bounce: Bounce = { item, landsOnSentinel: item.armed };
  const current: Swallow = { bounce, state: null };
  swallow = current;
  if (timed) {
    current.timer = setTimeout(() => {
      if (swallow !== current) {
        return;
      }
      swallow = null;
      if (bounce.settle) {
        bounce.settle(true);
        return;
      }
      if (stack.includes(item) && item.pending) {
        item.armed = true;
      }
    }, BOUNCE_TIMEOUT);
  }
  if (steps === 1) {
    window.history.forward();
    return;
  }
  window.history.go(steps);
}

function returnToSentinel(item: Blocker, steps: number): void {
  clearSwallow();
  swallow = {
    bounce: {
      item,
      landsOnSentinel: true,
      settle: (onSentinel) => {
        if (onSentinel && stack.includes(item)) {
          item.armed = true;
        }
      },
    },
    state: null,
  };
  window.history.go(steps);
}

function settleAfterBounce(
  item: Blocker,
  settle: (onSentinel: boolean) => void
): boolean {
  const bounce = swallow?.bounce;
  if (bounce?.item !== item) {
    return false;
  }
  bounce.settle = settle;
  return true;
}

function onPopState(event: PopStateEvent): void {
  if (swallow) {
    const { bounce, state } = swallow;
    clearSwallow();
    event.stopImmediatePropagation();
    if (bounce) {
      bounce.settle?.(bounce.landsOnSentinel);
      return;
    }
    window.history.replaceState(
      unmarked(state ?? event.state),
      "",
      window.location.href
    );
    return;
  }
  if (event.state === null) {
    return;
  }
  const item = stack.findLast((blocker) => blocker.armed || blocker.pending);
  if (!item) {
    return;
  }
  event.stopImmediatePropagation();
  if (item.pending) {
    const offset = sentinelOffset(item);
    if (offset === undefined) {
      const onSentinel = isOwnSentinel(item, event.state);
      if (onSentinel === true) {
        item.armed = true;
        return;
      }
      bounceBack(item, onSentinel === undefined);
      return;
    }
    if (offset >= 0) {
      item.armed = true;
      item.home = offset;
    } else if (offset !== item.home) {
      bounceBack(item, false, item.home - offset);
    }
    return;
  }
  if (isOnOrAboveSentinel(item, event.state)) {
    return;
  }
  item.home = sentinelOffset(item) ?? -1;
  item.armed = false;
  item.pending = true;
  item.onBack();
}

function disarmWhenMoved(url: string): void {
  for (const blocker of stack) {
    if ((blocker.armed || blocker.pending) && blocker.url !== pathOf(url)) {
      blocker.armed = false;
      blocker.pending = false;
    }
  }
}

/**
 * Registers the popstate listener. Call it before `createInertiaApp`: the
 * browser runs `window` popstate listeners in registration order, so the
 * guard has to come before Inertia's own.
 */
export function installHistoryBlocker(): void {
  if (popstateInstalled || typeof window === "undefined") {
    return;
  }
  popstateInstalled = true;
  window.addEventListener("popstate", onPopState, { capture: true });
}

function install(): void {
  installHistoryBlocker();
  if (installed) {
    return;
  }
  installed = true;
  router.on("navigate", (event) => disarmWhenMoved(event.detail.page.url));
  router.on("success", (event) => disarmWhenMoved(event.detail.page.url));
}

function push(blocker: Blocker): void {
  marks += 1;
  blocker.mark = marks;
  window.history.pushState(marked(blocker.state, marks), "", blocker.href);
  blocker.key = entryKey();
  blocker.armed = true;
  blocker.pending = false;
}

function pushSentinel(blocker: Blocker): void {
  blocker.state = unmarked(window.history.state);
  blocker.href = window.location.href;
  blocker.url = pathOf(window.location.href);
  push(blocker);
}

function popEntry(steps = 1): void {
  clearSwallow();
  swallow = { state: window.history.state };
  if (steps > 1) {
    window.history.go(-steps);
    return;
  }
  window.history.back();
}

function popSilently(item: Blocker): void {
  const wasCurrent =
    item.armed &&
    stack.at(-1) === item &&
    item.url === pathOf(window.location.href);
  const abandonedBack = item.pending && hasLeftFormEntries(item);
  const steps = Math.max(sentinelOffset(item) ?? 0, 0) + 1;
  item.armed = false;
  item.pending = false;
  const deferred = settleAfterBounce(item, (onSentinel) => {
    const offset = sentinelOffset(item);
    if (offset === undefined ? onSentinel : offset >= 0) {
      popEntry((offset ?? 0) + 1);
    } else if (offset !== undefined && offset < -1) {
      replayPopState();
    }
  });
  if (deferred) {
    return;
  }
  if (wasCurrent) {
    popEntry(steps);
  } else if (abandonedBack) {
    replayPopState();
  }
}

function goBack(steps: number): void {
  if (steps === 1) {
    window.history.back();
    return;
  }
  window.history.go(-steps);
}

function finishLeave(item: Blocker, onSentinel: boolean): void {
  if (hasLeftFormEntries(item)) {
    replayPopState();
    return;
  }
  const offset = sentinelOffset(item);
  if (offset === undefined) {
    goBack(onSentinel ? 2 : 1);
    return;
  }
  goBack(offset + 2);
}

function finishStay(item: Blocker, onSentinel: boolean): void {
  const offset = sentinelOffset(item);
  if (offset === undefined ? onSentinel : offset >= 0) {
    item.armed = true;
  } else if (offset !== undefined && offset < -1) {
    returnToSentinel(item, -offset);
  } else if (stack.includes(item)) {
    push(item);
  }
}

/** True while the newest history entry is a blocker's sentinel. */
export function isSentinelCurrent(): boolean {
  const top = stack.at(-1);
  return top?.armed === true && top.url === pathOf(window.location.href);
}

/** Test-only: forgets every blocker and pending popstate swallow. */
export function resetHistoryBlocker(): void {
  stack.length = 0;
  clearSwallow();
}

export type HistoryBlocker = {
  stay: () => void;
  leave: () => void;
  leaveByVisit: (visit: (replace: boolean) => void) => void;
  release: () => void;
};

/**
 * Holds one extra history entry while `active`, so the browser's Back
 * button (and the mobile back gesture) lands on it instead of leaving the
 * page. Inertia cannot cancel `popstate`; this is the only way to ask first.
 */
export function useHistoryBlocker(
  active: boolean,
  onBlockedBack: () => void
): HistoryBlocker {
  const blocker = useRef<Blocker>({
    armed: false,
    home: 0,
    href: null,
    key: null,
    mark: 0,
    onBack: onBlockedBack,
    pending: false,
    state: null,
    url: null,
  });
  blocker.current.onBack = onBlockedBack;

  useEffect(() => {
    if (!active) {
      return;
    }
    install();
    const item = blocker.current;
    stack.push(item);
    pushSentinel(item);

    return () => {
      popSilently(item);
      const index = stack.indexOf(item);
      if (index >= 0) {
        stack.splice(index, 1);
      }
    };
  }, [active]);

  return {
    leave: () => {
      const item = blocker.current;
      const index = stack.indexOf(item);
      if (index >= 0) {
        stack.splice(index, 1);
      }
      const onSentinel = item.armed;
      item.armed = false;
      item.pending = false;
      if (!settleAfterBounce(item, (landed) => finishLeave(item, landed))) {
        finishLeave(item, onSentinel);
      }
    },
    leaveByVisit: (visit) => {
      const item = blocker.current;
      const offset = sentinelOffset(item);
      if (!(item.armed && offset !== undefined && offset > 0)) {
        visit(isSentinelCurrent());
        return;
      }
      clearSwallow();
      swallow = {
        bounce: { item, landsOnSentinel: true, settle: () => visit(true) },
        state: null,
      };
      window.history.go(-offset);
    },
    release: () => popSilently(blocker.current),
    stay: () => {
      const item = blocker.current;
      item.pending = false;
      if (!settleAfterBounce(item, (landed) => finishStay(item, landed))) {
        finishStay(item, item.armed);
      }
    },
  };
}
