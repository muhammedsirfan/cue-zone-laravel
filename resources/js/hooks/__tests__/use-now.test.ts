import { act, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useNow } from "../use-now";

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(new Date("2026-10-09T12:00:00Z"));
});

afterEach(() => {
  vi.useRealTimers();
});

describe("useNow", () => {
  it("returns the current time and advances on each interval", () => {
    const { result } = renderHook(() => useNow(60_000));
    const start = result.current;

    act(() => {
      vi.advanceTimersByTime(60_000);
    });

    expect(result.current - start).toBe(60_000);
  });

  it("stops ticking once unmounted", () => {
    const { unmount } = renderHook(() => useNow(1000));

    unmount();

    expect(vi.getTimerCount()).toBe(0);
  });
});
