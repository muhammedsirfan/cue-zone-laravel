import { act, renderHook } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { clearInstallPrompt } from "@/lib/install-prompt";
import { useInstallPrompt } from "../use-install-prompt";

/** A stand-in for the non-standard Chromium install event. */
function beforeInstallPromptEvent(
  outcome: "accepted" | "dismissed" = "accepted"
) {
  const event = new Event("beforeinstallprompt") as Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
  };

  event.prompt = vi.fn().mockResolvedValue(undefined);
  event.userChoice = Promise.resolve({ outcome });

  return event;
}

function mockDisplayMode(standalone: boolean) {
  window.matchMedia = vi.fn().mockImplementation((query: string) => ({
    addEventListener: vi.fn(),
    addListener: vi.fn(),
    dispatchEvent: vi.fn(),
    matches: standalone && query.includes("standalone"),
    media: query,
    onchange: null,
    removeEventListener: vi.fn(),
    removeListener: vi.fn(),
  }));
}

describe("useInstallPrompt", () => {
  beforeEach(() => {
    // The prompt is held in a module-scope store that outlives a single test.
    clearInstallPrompt();
    mockDisplayMode(false);
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("offers no install until the browser says the app is installable", () => {
    const { result } = renderHook(() => useInstallPrompt());

    expect(result.current.canInstall).toBe(false);
  });

  it("offers an install once beforeinstallprompt fires", () => {
    const { result } = renderHook(() => useInstallPrompt());

    act(() => {
      window.dispatchEvent(beforeInstallPromptEvent());
    });

    expect(result.current.canInstall).toBe(true);
  });

  it("suppresses the browser's default install banner", () => {
    renderHook(() => useInstallPrompt());
    const event = beforeInstallPromptEvent();
    const preventDefault = vi.spyOn(event, "preventDefault");

    act(() => {
      window.dispatchEvent(event);
    });

    expect(preventDefault).toHaveBeenCalled();
  });

  it("reports the user's choice and consumes the one-shot event", async () => {
    const { result } = renderHook(() => useInstallPrompt());

    act(() => {
      window.dispatchEvent(beforeInstallPromptEvent("accepted"));
    });

    let outcome: string | undefined;

    await act(async () => {
      outcome = await result.current.promptInstall();
    });

    expect(outcome).toBe("accepted");
    // The event cannot be reused, so the button must disappear.
    expect(result.current.canInstall).toBe(false);
  });

  it("reports unavailable when there is nothing to prompt with", async () => {
    const { result } = renderHook(() => useInstallPrompt());

    await expect(result.current.promptInstall()).resolves.toBe("unavailable");
  });

  it("hides the install affordance once the app is installed", () => {
    const { result } = renderHook(() => useInstallPrompt());

    act(() => {
      window.dispatchEvent(beforeInstallPromptEvent());
    });
    act(() => {
      window.dispatchEvent(new Event("appinstalled"));
    });

    expect(result.current.installed).toBe(true);
    expect(result.current.canInstall).toBe(false);
  });

  it("offers an install to a component mounted after the event fired", () => {
    // Chromium fires this once, before hydration and before any Inertia visit.
    act(() => {
      window.dispatchEvent(beforeInstallPromptEvent());
    });

    const { result } = renderHook(() => useInstallPrompt());

    expect(result.current.canInstall).toBe(true);
  });

  it("treats an already-standalone window as installed", () => {
    mockDisplayMode(true);

    const { result } = renderHook(() => useInstallPrompt());

    expect(result.current.installed).toBe(true);
  });
});
