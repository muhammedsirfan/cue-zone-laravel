import { render, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const showNotification = vi.fn();
const toastInfo = vi.fn();
const onMessage = vi.fn();
const playChime = vi.fn();
const getMessagingIfSupported = vi.fn();

let swRegistration: unknown = { showNotification };

vi.mock("@inertiajs/react", () => ({
  router: { visit: vi.fn() },
  usePage: () => ({ props: { auth: { user: { id: 1 } } } }),
}));

vi.mock("@/hooks/use-service-worker", () => ({
  useServiceWorker: () => ({
    applyUpdate: vi.fn(),
    registration: swRegistration,
    supported: true,
    updateAvailable: false,
  }),
}));

vi.mock("@/lib/firebase", () => ({
  getMessagingIfSupported: () => getMessagingIfSupported(),
}));

vi.mock("@/lib/toast", () => ({
  toast: { info: (...args: unknown[]) => toastInfo(...args) },
}));

vi.mock("@/hooks/use-notification-sound", () => ({
  useNotificationSound: () => ({ play: playChime }),
}));

vi.mock("firebase/messaging", () => ({
  onMessage: (...args: unknown[]) => onMessage(...args),
}));

/** Delivers a push through the registered foreground handler. */
async function deliver(data: Record<string, string>) {
  const { WebPushListener } = await import("../web-push-listener");

  render(<WebPushListener />);

  await waitFor(() => expect(onMessage).toHaveBeenCalled());

  const handler = onMessage.mock.calls[0][1] as (p: unknown) => void;
  handler({ data });
}

describe("WebPushListener", () => {
  beforeEach(() => {
    swRegistration = { showNotification };
    getMessagingIfSupported.mockResolvedValue({});
    Object.defineProperty(globalThis, "Notification", {
      configurable: true,
      value: { permission: "granted" },
      writable: true,
    });
  });

  afterEach(() => {
    vi.clearAllMocks();
    vi.resetModules();
  });

  it("shows a toast when the user is actually looking at the tab", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);

    await deliver({ body: "All green.", title: "Deploy finished" });

    expect(toastInfo).toHaveBeenCalledWith(
      "Deploy finished",
      expect.objectContaining({ description: "All green." })
    );
    expect(showNotification).not.toHaveBeenCalled();
    expect(playChime).toHaveBeenCalledTimes(1);
  });

  it("keeps the toast silent when the push was sent without sound", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);

    await deliver({ body: "b", sound: "0", title: "Quiet" });

    expect(toastInfo).toHaveBeenCalledWith("Quiet", expect.anything());
    expect(playChime).not.toHaveBeenCalled();
  });

  it("uses a shared toast id so a broadcast of the same message collapses", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);

    await deliver({ body: "All green.", title: "Deploy finished" });

    expect(toastInfo).toHaveBeenCalledWith(
      "Deploy finished",
      expect.objectContaining({ id: "notice:Deploy finished:All green." })
    );
  });

  it("shows a system notification when the window is not focused", async () => {
    // Firebase still calls this the foreground, because the tab is visible —
    // but a toast in a window behind another app is never seen.
    vi.spyOn(document, "hasFocus").mockReturnValue(false);

    await deliver({ body: "All green.", title: "Deploy finished" });

    expect(showNotification).toHaveBeenCalledWith(
      "Deploy finished",
      expect.objectContaining({ body: "All green." })
    );
    expect(toastInfo).not.toHaveBeenCalled();
    expect(playChime).not.toHaveBeenCalled();
  });

  it("carries the sound option through to the unfocused notification", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(false);

    await deliver({ body: "b", sound: "0", title: "Quiet" });

    expect(showNotification).toHaveBeenCalledWith(
      "Quiet",
      expect.objectContaining({ renotify: false, silent: true })
    );
  });

  it("tags the notification per campaign, as the worker does", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(false);

    await deliver({ body: "b", tag: "campaign-uuid", title: "T" });

    expect(showNotification).toHaveBeenCalledWith(
      "T",
      expect.objectContaining({ renotify: true, tag: "campaign-uuid" })
    );
  });

  it("falls back to a toast when no worker is registered", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(false);
    swRegistration = null;

    await deliver({ body: "b", title: "T" });

    // Better a toast nobody sees than nothing at all.
    expect(toastInfo).toHaveBeenCalled();
    expect(showNotification).not.toHaveBeenCalled();
  });

  it("ignores a payload with no title", async () => {
    vi.spyOn(document, "hasFocus").mockReturnValue(true);

    await deliver({ body: "orphaned" });

    expect(toastInfo).not.toHaveBeenCalled();
    expect(showNotification).not.toHaveBeenCalled();
  });
});
