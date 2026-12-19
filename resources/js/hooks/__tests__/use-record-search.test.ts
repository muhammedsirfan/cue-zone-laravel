import { act, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { useRecordSearch } from "../use-record-search";

const payload = {
  groups: [
    {
      items: [{ description: null, label: "Zelda Quark", url: "/users/1" }],
      label: "Users",
    },
  ],
};

const fetchMock = vi.fn();

beforeEach(() => {
  vi.useFakeTimers();
  fetchMock.mockReset();
  fetchMock.mockResolvedValue({ json: async () => payload, ok: true });
  vi.stubGlobal("fetch", fetchMock);
});

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe("useRecordSearch", () => {
  it("does nothing under 2 characters", async () => {
    const { result } = renderHook(() => useRecordSearch("a"));

    await act(async () => {
      await vi.advanceTimersByTimeAsync(500);
    });

    expect(fetchMock).not.toHaveBeenCalled();
    expect(result.current).toEqual({
      groups: [],
      loading: false,
      settledTerm: "",
    });
  });

  it("debounces, fetches and returns the groups", async () => {
    const { result } = renderHook(() => useRecordSearch("ab"));

    expect(result.current.loading).toBe(true);
    expect(fetchMock).not.toHaveBeenCalled();

    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toContain("q=ab");
    expect(init.signal).toBeInstanceOf(AbortSignal);
    expect(result.current.loading).toBe(false);
    expect(result.current.groups).toEqual(payload.groups);
    expect(result.current.settledTerm).toBe("ab");
  });

  it("clears the previous term's groups until the next term settles", async () => {
    const { result, rerender } = renderHook(({ q }) => useRecordSearch(q), {
      initialProps: { q: "ad" },
    });

    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });

    expect(result.current.groups).toEqual(payload.groups);
    expect(result.current.settledTerm).toBe("ad");

    rerender({ q: "adm" });

    expect(result.current.groups).toEqual([]);
    expect(result.current.loading).toBe(true);
    expect(result.current.settledTerm).toBe("ad");

    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });

    expect(fetchMock).toHaveBeenLastCalledWith(
      expect.stringContaining("q=adm"),
      expect.anything()
    );
    expect(result.current.groups).toEqual(payload.groups);
    expect(result.current.loading).toBe(false);
    expect(result.current.settledTerm).toBe("adm");
  });

  it("collapses rapid typing into one fetch for the last term", async () => {
    const { rerender } = renderHook(({ q }) => useRecordSearch(q), {
      initialProps: { q: "ab" },
    });

    await act(async () => {
      await vi.advanceTimersByTimeAsync(100);
    });
    rerender({ q: "abc" });
    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock.mock.calls[0][0]).toContain("q=abc");
  });

  it("aborts a superseded in-flight request", async () => {
    fetchMock.mockImplementation(() => new Promise(() => undefined));
    const { rerender } = renderHook(({ q }) => useRecordSearch(q), {
      initialProps: { q: "ab" },
    });

    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });
    const { signal } = fetchMock.mock.calls[0][1];
    expect(signal.aborted).toBe(false);

    rerender({ q: "abc" });

    expect(signal.aborted).toBe(true);
  });

  it("never sets groups from a request that resolved after it was aborted", async () => {
    let resolveAborted: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveAborted = resolve;
        })
    );

    const { result, rerender } = renderHook(({ q }) => useRecordSearch(q), {
      initialProps: { q: "ab" },
    });

    await act(async () => {
      await vi.advanceTimersByTimeAsync(200);
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);

    rerender({ q: "abc" });

    await act(async () => {
      resolveAborted({ json: async () => payload, ok: true });
      await vi.advanceTimersByTimeAsync(0);
    });

    expect(result.current.groups).toEqual([]);
    expect(result.current.loading).toBe(true);
  });
});
