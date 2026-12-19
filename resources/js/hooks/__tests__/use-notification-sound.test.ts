import { act, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const oscillatorStart = vi.fn();
const resume = vi.fn().mockResolvedValue(undefined);
let contexts = 0;

class FakeAudioContext {
  currentTime = 0;
  destination = {};
  resume = resume;
  constructor() {
    contexts += 1;
  }
  createGain() {
    return {
      connect: vi.fn(),
      gain: {
        exponentialRampToValueAtTime: vi.fn(),
        setValueAtTime: vi.fn(),
      },
    };
  }
  createOscillator() {
    return {
      connect: vi.fn(),
      frequency: { value: 0 },
      start: oscillatorStart,
      stop: vi.fn(),
      type: "sine",
    };
  }
}

vi.stubGlobal("AudioContext", FakeAudioContext);
window.AudioContext = FakeAudioContext as unknown as typeof AudioContext;

const { STORAGE_KEY, useNotificationSound } = await import(
  "../use-notification-sound"
);

const interact = () => window.dispatchEvent(new Event("pointerdown"));

let clock = Date.now();

describe("useNotificationSound", () => {
  beforeEach(() => {
    localStorage.clear();
    oscillatorStart.mockClear();
    // Each case starts clear of the previous case's throttle window.
    clock += 10_000;
    vi.useFakeTimers({ toFake: ["Date"] });
    vi.setSystemTime(clock);
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it("plays nothing before the user has interacted with the page", () => {
    const { result } = renderHook(() => useNotificationSound());

    // The autoplay rule: audio is locked until a gesture.
    result.current.play();

    expect(oscillatorStart).not.toHaveBeenCalled();
  });

  it("creates and resumes the audio context inside the first gesture", () => {
    renderHook(() => useNotificationSound());

    // iOS Safari only unlocks audio from within a gesture handler.
    expect(contexts).toBe(0);
    interact();

    expect(contexts).toBe(1);
    expect(resume).toHaveBeenCalled();
  });

  it("plays a two-tone chime after a gesture", () => {
    const { result } = renderHook(() => useNotificationSound());
    interact();

    result.current.play();

    expect(oscillatorStart).toHaveBeenCalledTimes(2);
  });

  it("stays silent while muted", () => {
    const { result } = renderHook(() => useNotificationSound());
    interact();

    act(() => result.current.setMuted(true));
    result.current.play();

    expect(result.current.muted).toBe(true);
    expect(oscillatorStart).not.toHaveBeenCalled();
  });

  it("follows a mute toggled in another tab", () => {
    const { result } = renderHook(() => useNotificationSound());
    expect(result.current.muted).toBe(false);

    act(() => {
      localStorage.setItem(STORAGE_KEY, "1");
      window.dispatchEvent(new StorageEvent("storage", { key: STORAGE_KEY }));
    });

    expect(result.current.muted).toBe(true);
  });

  it("still mutes for this page view when storage is blocked", () => {
    const { result } = renderHook(() => useNotificationSound());
    interact();
    vi.spyOn(Storage.prototype, "getItem").mockImplementation(() => {
      throw new Error("blocked");
    });
    vi.spyOn(Storage.prototype, "setItem").mockImplementation(() => {
      throw new Error("blocked");
    });

    act(() => result.current.setMuted(true));
    result.current.play();

    expect(result.current.muted).toBe(true);
    expect(oscillatorStart).not.toHaveBeenCalled();

    vi.restoreAllMocks();
    act(() => result.current.setMuted(false));
  });

  it("chimes once for arrivals that land together", () => {
    const { result } = renderHook(() => useNotificationSound());
    interact();

    result.current.play();
    result.current.play();
    expect(oscillatorStart).toHaveBeenCalledTimes(2);

    vi.setSystemTime(Date.now() + 1500);
    result.current.play();
    expect(oscillatorStart).toHaveBeenCalledTimes(4);
  });
});
