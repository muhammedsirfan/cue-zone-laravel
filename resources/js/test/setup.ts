import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterAll, afterEach, beforeAll } from "vitest";
import { server } from "./server";

// jsdom ships no ResizeObserver; cmdk (the popover/command palette behind the
// column view options and the faceted filters) constructs one on mount.
if (!globalThis.ResizeObserver) {
  globalThis.ResizeObserver = class {
    disconnect() {
      // no-op
    }
    observe() {
      // no-op
    }
    unobserve() {
      // no-op
    }
  };
}

// jsdom has no matchMedia; useIsMobile reads it on mount.
if (!window.matchMedia) {
  window.matchMedia = (query: string) =>
    ({
      addEventListener: () => undefined,
      addListener: () => undefined,
      dispatchEvent: () => false,
      matches: false,
      media: query,
      onchange: null,
      removeEventListener: () => undefined,
      removeListener: () => undefined,
    }) as MediaQueryList;
}

// Also absent from jsdom, and called by cmdk when it highlights an item.
if (!Element.prototype.scrollIntoView) {
  Element.prototype.scrollIntoView = () => {
    // no-op
  };
}

// ProseMirror measures the selection when it scrolls it into view; jsdom's
// Range implements neither method, so give it empty/zero geometry.
if (!Range.prototype.getClientRects) {
  const emptyRect: DOMRect = {
    bottom: 0,
    height: 0,
    left: 0,
    right: 0,
    toJSON: () => ({}),
    top: 0,
    width: 0,
    x: 0,
    y: 0,
  };
  const emptyRectList = Object.assign([], {
    item: () => null,
  }) as unknown as DOMRectList;

  Range.prototype.getClientRects = () => emptyRectList;
  Range.prototype.getBoundingClientRect = () => emptyRect;
}

// `onUnhandledFrame: "error"` is the point of using msw at all here: a fetch
// nobody stubbed fails loudly instead of returning undefined and surfacing three
// assertions later as an unrelated null.
beforeAll(() => {
  server.listen({ onUnhandledFrame: "error" });
});

afterEach(() => {
  cleanup();
  server.resetHandlers();
});

afterAll(() => {
  server.close();
});
