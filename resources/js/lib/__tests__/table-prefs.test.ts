import { beforeEach, describe, expect, it, vi } from "vitest";
import { readPref, subscribePref, writePref } from "@/lib/table-prefs";

const isNumber = (value: unknown): value is number => typeof value === "number";

beforeEach(() => {
  localStorage.clear();
});

describe("readPref", () => {
  it("returns the fallback for missing, malformed or wrong-typed values", () => {
    expect(readPref("x:missing", 7, isNumber)).toBe(7);

    localStorage.setItem("x:malformed", "{not json");
    expect(readPref("x:malformed", 7, isNumber)).toBe(7);

    localStorage.setItem("x:wrong", JSON.stringify("text"));
    expect(readPref("x:wrong", 7, isNumber)).toBe(7);
  });

  it("returns a stored value that passes the guard", () => {
    localStorage.setItem("x:ok", JSON.stringify(3));

    expect(readPref("x:ok", 7, isNumber)).toBe(3);
  });
});

describe("writePref", () => {
  it("stores JSON that readPref reads back", () => {
    writePref("x:round-trip", 9);

    expect(localStorage.getItem("x:round-trip")).toBe("9");
    expect(readPref("x:round-trip", 0, isNumber)).toBe(9);
  });

  it("notifies subscribers of that key in the same tab", () => {
    const same = vi.fn();
    const other = vi.fn();
    const stopSame = subscribePref("x:notify", same);
    const stopOther = subscribePref("x:other", other);

    writePref("x:notify", 1);

    expect(same).toHaveBeenCalledTimes(1);
    expect(other).not.toHaveBeenCalled();

    stopSame();
    stopOther();
  });

  it("stops notifying after unsubscribe", () => {
    const callback = vi.fn();
    subscribePref("x:stop", callback)();

    writePref("x:stop", 1);

    expect(callback).not.toHaveBeenCalled();
  });
});

describe("subscribePref", () => {
  it("notifies on a storage event from another tab for that key only", () => {
    const callback = vi.fn();
    const stop = subscribePref("x:cross-tab", callback);

    window.dispatchEvent(new StorageEvent("storage", { key: "x:unrelated" }));
    expect(callback).not.toHaveBeenCalled();

    window.dispatchEvent(new StorageEvent("storage", { key: "x:cross-tab" }));
    expect(callback).toHaveBeenCalledTimes(1);

    stop();
    window.dispatchEvent(new StorageEvent("storage", { key: "x:cross-tab" }));
    expect(callback).toHaveBeenCalledTimes(1);
  });
});
