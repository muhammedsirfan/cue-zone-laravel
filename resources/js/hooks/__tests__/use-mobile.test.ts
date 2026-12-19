import { renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useIsMobile } from "../use-mobile";

beforeEach(() => {
  vi.stubGlobal("innerWidth", 900);
  vi.stubGlobal(
    "matchMedia",
    vi.fn(() => ({
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }))
  );
});

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("useIsMobile", () => {
  it("treats widths under the default 1024 breakpoint as mobile", () => {
    const { result } = renderHook(() => useIsMobile());

    expect(result.current).toBe(true);
  });

  it("honours an explicit breakpoint", () => {
    const { result } = renderHook(() => useIsMobile(768));

    expect(result.current).toBe(false);
  });

  it("is already true on the first render at a phone width", () => {
    vi.stubGlobal("innerWidth", 375);
    const seen: boolean[] = [];

    renderHook(() => {
      const value = useIsMobile(768);
      seen.push(value);
      return value;
    });

    expect(seen[0]).toBe(true);
  });
});
