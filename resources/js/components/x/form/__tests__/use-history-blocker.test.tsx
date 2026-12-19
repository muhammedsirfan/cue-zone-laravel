import { act, cleanup, render } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

let navigateHandler:
  | ((event: { detail: { page: { url: string } } }) => void)
  | undefined;
vi.mock("@inertiajs/react", () => ({
  router: {
    on: (name: string, handler: typeof navigateHandler) => {
      if (name === "navigate") {
        navigateHandler = handler;
      }
      return () => undefined;
    },
  },
}));

const { useHistoryBlocker, isSentinelCurrent, resetHistoryBlocker } =
  await import("../use-history-blocker");
const { installFakeHistory, removeFakeHistory } = await import(
  "./fake-history"
);

function Probe({ active, onBack }: { active: boolean; onBack: () => void }) {
  const blocker = useHistoryBlocker(active, onBack);
  (globalThis as { blocker?: typeof blocker }).blocker = blocker;
  return null;
}

function popState() {
  window.dispatchEvent(new PopStateEvent("popstate", { state: { page: {} } }));
}

beforeEach(() => {
  vi.restoreAllMocks();
});

afterEach(() => {
  cleanup();
  resetHistoryBlocker();
  removeFakeHistory();
});

describe("useHistoryBlocker", () => {
  it("pushes one sentinel entry when armed", () => {
    const push = vi.spyOn(window.history, "pushState");
    render(<Probe active onBack={vi.fn()} />);
    expect(push).toHaveBeenCalledOnce();
    expect(isSentinelCurrent()).toBe(true);
  });

  it("blocks a back step and stops Inertia's listener", () => {
    const onBack = vi.fn();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    render(<Probe active onBack={onBack} />);
    act(() => popState());
    expect(onBack).toHaveBeenCalledOnce();
    expect(inertia).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);
  });

  it("keeps Inertia out while the dialog is open and undoes the second Back", () => {
    const push = vi.spyOn(window.history, "pushState");
    const forward = vi
      .spyOn(window.history, "forward")
      .mockImplementation(() => undefined);
    const onBack = vi.fn();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    render(<Probe active onBack={onBack} />);
    act(() => {
      popState();
      popState();
    });
    expect(onBack).toHaveBeenCalledOnce();
    expect(inertia).not.toHaveBeenCalled();
    expect(push).toHaveBeenCalledOnce();
    expect(forward).toHaveBeenCalledOnce();
    window.removeEventListener("popstate", inertia);
  });

  it("ignores hash-only popstates with no state", () => {
    const onBack = vi.fn();
    render(<Probe active onBack={onBack} />);
    act(() => {
      window.dispatchEvent(new PopStateEvent("popstate", { state: null }));
    });
    expect(onBack).not.toHaveBeenCalled();
  });

  it("stay re-pushes the sentinel's own url and state, not the current ones", () => {
    window.history.replaceState({ page: "form" }, "", "/form");
    const push = vi.spyOn(window.history, "pushState");
    render(<Probe active onBack={vi.fn()} />);
    act(() => popState());
    window.history.replaceState({ page: "other" }, "", "/other");
    act(() =>
      (globalThis as { blocker?: { stay: () => void } }).blocker?.stay()
    );
    expect(push).toHaveBeenLastCalledWith(
      { __xSentinel: expect.any(Number), page: "form" },
      "",
      `${window.location.origin}/form`
    );
    window.history.replaceState(null, "", "/");
  });

  it("resyncs history.state when a released sentinel's popstate is swallowed", () => {
    vi.spyOn(window.history, "back").mockImplementation(() => undefined);
    const replace = vi.spyOn(window.history, "replaceState");
    const { rerender } = render(<Probe active onBack={vi.fn()} />);
    window.history.replaceState({ page: "fresh" }, "", window.location.href);
    replace.mockClear();
    rerender(<Probe active={false} onBack={vi.fn()} />);
    act(() => popState());
    expect(replace).toHaveBeenCalledWith(
      { page: "fresh" },
      "",
      expect.any(String)
    );
  });

  it("exposes release, which pops the sentinel silently", () => {
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    render(<Probe active onBack={vi.fn()} />);
    act(() =>
      (globalThis as { blocker?: { release: () => void } }).blocker?.release()
    );
    expect(back).toHaveBeenCalledOnce();
    expect(isSentinelCurrent()).toBe(false);
  });

  it("stay re-pushes the sentinel", () => {
    const push = vi.spyOn(window.history, "pushState");
    render(<Probe active onBack={vi.fn()} />);
    act(() => popState());
    act(() =>
      (globalThis as { blocker?: { stay: () => void } }).blocker?.stay()
    );
    expect(push).toHaveBeenCalledTimes(2);
  });

  it("leave goes back for real", () => {
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    render(<Probe active onBack={vi.fn()} />);
    act(() => popState());
    act(() =>
      (globalThis as { blocker?: { leave: () => void } }).blocker?.leave()
    );
    expect(back).toHaveBeenCalledOnce();
  });

  it("pops the sentinel silently when disarmed while current", () => {
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    const { rerender } = render(<Probe active onBack={vi.fn()} />);
    rerender(<Probe active={false} onBack={vi.fn()} />);
    expect(back).toHaveBeenCalledOnce();
    act(() => popState());
    expect(inertia).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);
  });

  it("keeps the sentinel across a same-URL navigate", () => {
    render(<Probe active onBack={vi.fn()} />);
    act(() =>
      navigateHandler?.({ detail: { page: { url: window.location.pathname } } })
    );
    expect(isSentinelCurrent()).toBe(true);
  });

  it("forgets the sentinel after a navigate to another URL", () => {
    render(<Probe active onBack={vi.fn()} />);
    act(() => navigateHandler?.({ detail: { page: { url: "/elsewhere" } } }));
    expect(isSentinelCurrent()).toBe(false);
  });

  it("hands a multi-step Back to Inertia when released while it waits for an answer", () => {
    const history = installFakeHistory({
      navigation: true,
      pages: [
        { page: "A", url: "/a" },
        { page: "B", url: "/list" },
      ],
    });
    const onBack = vi.fn();
    const { rerender } = render(<Probe active onBack={onBack} />);
    act(() => window.history.go(-2));
    expect(onBack).toHaveBeenCalledOnce();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    rerender(<Probe active={false} onBack={onBack} />);

    expect(history.position.index).toBe(0);
    expect(inertia).toHaveBeenCalledOnce();
    expect(inertia.mock.calls[0][0].state).toEqual({ page: "A" });
    window.removeEventListener("popstate", inertia);
  });

  it("never pops history when the sentinel was replaced by another URL", () => {
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    const { unmount } = render(<Probe active onBack={vi.fn()} />);
    window.history.replaceState(window.history.state, "", "/replaced");
    unmount();
    expect(back).not.toHaveBeenCalled();
    window.history.replaceState(window.history.state, "", "/");
  });
});

describe("useHistoryBlocker swallow flag", () => {
  it("does not swallow an unrelated popstate after a forward that never lands", async () => {
    const onBack = vi.fn();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    vi.spyOn(window.history, "forward").mockImplementation(() => undefined);
    render(<Probe active onBack={onBack} />);
    act(() => {
      popState();
      popState();
    });
    await act(() => new Promise((resolve) => setTimeout(resolve, 300)));
    act(() => {
      (globalThis as { blocker?: { leave: () => void } }).blocker?.leave();
    });
    window.dispatchEvent(
      new PopStateEvent("popstate", { state: { page: {} } })
    );

    expect(inertia).toHaveBeenCalledOnce();
    window.removeEventListener("popstate", inertia);
  });

  it("swallows the release popstate however late it arrives", () => {
    vi.useFakeTimers();
    vi.spyOn(window.history, "back").mockImplementation(() => undefined);
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    const { rerender } = render(<Probe active onBack={vi.fn()} />);
    rerender(<Probe active={false} onBack={vi.fn()} />);
    act(() => vi.advanceTimersByTime(5000));
    act(() => popState());

    expect(inertia).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);
    vi.useRealTimers();
  });

  it("holds a Leave pressed mid-bounce until the bounce lands, then goes back once", () => {
    vi.spyOn(window.history, "forward").mockImplementation(() => undefined);
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    const go = vi
      .spyOn(window.history, "go")
      .mockImplementation(() => undefined);
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    render(<Probe active onBack={vi.fn()} />);
    act(() => {
      popState();
      popState();
    });
    act(() =>
      (globalThis as { blocker?: { leave: () => void } }).blocker?.leave()
    );

    expect(back).not.toHaveBeenCalled();
    expect(go).not.toHaveBeenCalled();

    act(() => popState());

    expect(inertia).not.toHaveBeenCalled();
    expect(back).toHaveBeenCalledOnce();
    expect(go).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);
  });

  it("treats a bounce that never lands as a Forward onto the sentinel", () => {
    vi.useFakeTimers();
    vi.spyOn(window.history, "forward").mockImplementation(() => undefined);
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    const go = vi
      .spyOn(window.history, "go")
      .mockImplementation(() => undefined);
    render(<Probe active onBack={vi.fn()} />);
    act(() => {
      popState();
      popState();
    });
    act(() =>
      (globalThis as { blocker?: { leave: () => void } }).blocker?.leave()
    );
    act(() => vi.advanceTimersByTime(1000));

    expect(go).toHaveBeenCalledWith(-2);
    expect(back).not.toHaveBeenCalled();
    vi.useRealTimers();
  });
});

describe("installHistoryBlocker", () => {
  it("registers one popstate listener and a later blocker still intercepts", async () => {
    vi.resetModules();
    const fresh = await import("../use-history-blocker");
    const add = vi.spyOn(window, "addEventListener");
    fresh.installHistoryBlocker();
    fresh.installHistoryBlocker();
    const popstateAdds = add.mock.calls.filter(([name]) => name === "popstate");
    add.mockRestore();
    expect(popstateAdds).toHaveLength(1);

    const onBack = vi.fn();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    function Fresh() {
      fresh.useHistoryBlocker(true, onBack);
      return null;
    }
    render(<Fresh />);
    act(() => popState());
    expect(onBack).toHaveBeenCalledOnce();
    expect(inertia).not.toHaveBeenCalled();
    window.removeEventListener("popstate", inertia);
    fresh.resetHistoryBlocker();
  });
});
