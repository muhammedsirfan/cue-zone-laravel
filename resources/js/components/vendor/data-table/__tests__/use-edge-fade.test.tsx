import { render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useEdgeFade } from "../data-table-tabs";

// jsdom never scrolls and knows no gradient layout, so the scroller's metrics
// and direction are stubbed; the hook still measures a real attached element.
const metrics = vi.hoisted(() => ({
  clientWidth: 300,
  direction: "ltr",
  scrollLeft: 0,
  scrollWidth: 500,
}));

function Scroller() {
  const { ref, style } = useEdgeFade<HTMLDivElement>();

  return <div data-testid="scroller" ref={ref} style={style} />;
}

const mask = () => screen.getByTestId("scroller").style.maskImage;

beforeEach(() => {
  metrics.clientWidth = 300;
  metrics.direction = "ltr";
  metrics.scrollLeft = 0;
  metrics.scrollWidth = 500;

  vi.spyOn(HTMLElement.prototype, "clientWidth", "get").mockImplementation(
    () => metrics.clientWidth
  );
  vi.spyOn(HTMLElement.prototype, "scrollWidth", "get").mockImplementation(
    () => metrics.scrollWidth
  );
  vi.spyOn(HTMLElement.prototype, "scrollLeft", "get").mockImplementation(
    () => metrics.scrollLeft
  );
  vi.spyOn(window, "getComputedStyle").mockImplementation(
    () => ({ direction: metrics.direction }) as CSSStyleDeclaration
  );
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe("useEdgeFade", () => {
  it("fades the end in ltr before any scroll", () => {
    render(<Scroller />);

    expect(mask()).toContain("to right");
    expect(mask()).toMatch(/calc\(100% - 1\.5rem\), transparent\)$/u);
    expect(mask()).not.toMatch(/^[^,]*,\s*transparent/u);
  });

  it("fades only the start in ltr once scrolled to the end", () => {
    metrics.scrollLeft = 200;

    render(<Scroller />);

    expect(mask()).toMatch(/^linear-gradient\(to right, transparent/u);
    expect(mask()).not.toMatch(/calc\(100% - 1\.5rem\), transparent\)$/u);
  });

  it("shows no fade in ltr when everything fits", () => {
    metrics.clientWidth = 500;

    render(<Scroller />);

    expect(mask()).toBeFalsy();
  });

  it("fades the end in rtl at scroll position zero, gradient pointing left", () => {
    metrics.direction = "rtl";

    render(<Scroller />);

    expect(mask()).toContain("to left");
    expect(mask()).toMatch(/calc\(100% - 1\.5rem\), transparent\)$/u);
    expect(mask()).not.toMatch(/^[^,]*,\s*transparent/u);
  });

  it("fades only the start in rtl when scrolled to the end", () => {
    metrics.direction = "rtl";
    metrics.scrollLeft = -200;

    render(<Scroller />);

    expect(mask()).toMatch(/^linear-gradient\(to left, transparent/u);
    expect(mask()).not.toMatch(/calc\(100% - 1\.5rem\), transparent\)$/u);
  });
});
