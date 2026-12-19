import { renderHook, waitFor } from "@testing-library/react";
import { HttpResponse, http } from "msw";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { server } from "@/test/server";

const getMessagingIfSupported = vi.fn();
const isFirebaseConfigured = vi.fn();
const getToken = vi.fn();

/** Swapped per test: the background refresh only runs once a worker exists. */
let swRegistration: unknown = null;

vi.mock("@/lib/firebase", () => ({
  getMessagingIfSupported: () => getMessagingIfSupported(),
  isFirebaseConfigured: () => isFirebaseConfigured(),
  vapidKey: "test-vapid-key",
}));

vi.mock("../use-service-worker", () => ({
  useServiceWorker: () => ({
    applyUpdate: vi.fn(),
    registration: swRegistration,
    supported: true,
    updateAvailable: false,
  }),
}));

vi.mock("firebase/messaging", () => ({
  deleteToken: vi.fn(),
  getToken: (...args: unknown[]) => getToken(...args),
}));

vi.mock("@/generated/routes/devices", () => ({
  register: { url: () => "/api/devices" },
  unregister: { url: () => "/api/devices" },
}));

/**
 * jsdom does not define `maxTouchPoints`, so these are defined outright.
 */
function mockUserAgent(ua: string, platform = "MacIntel", touchPoints = 0) {
  for (const [key, value] of Object.entries({
    maxTouchPoints: touchPoints,
    platform,
    userAgent: ua,
  })) {
    Object.defineProperty(navigator, key, {
      configurable: true,
      get: () => value,
    });
  }
}

function mockStandalone(standalone: boolean) {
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

async function loadHook() {
  await import("firebase/messaging");
  const { useWebPush } = await import("../use-web-push");

  return useWebPush;
}

describe("useWebPush", () => {
  // Counted rather than spied on: the assertions care that the device reached
  // the server, not that a particular global was invoked.
  let registrations = 0;

  beforeEach(() => {
    isFirebaseConfigured.mockReturnValue(true);
    getMessagingIfSupported.mockResolvedValue({});
    mockUserAgent("Mozilla/5.0 (Macintosh) Chrome/120 Safari/537");
    mockStandalone(false);
    swRegistration = null;
    getToken.mockResolvedValue("fcm-token");
    registrations = 0;
    server.use(
      http.post("/api/devices", () => {
        registrations += 1;
        return HttpResponse.json({});
      }),
      http.delete("/api/devices", () => HttpResponse.json({}))
    );

    Object.defineProperty(globalThis, "Notification", {
      configurable: true,
      value: { permission: "default", requestPermission: vi.fn() },
      writable: true,
    });
  });

  afterEach(() => {
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    vi.resetModules();
  });

  it("reports unconfigured when the app has no Firebase credentials", async () => {
    isFirebaseConfigured.mockReturnValue(false);
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("unconfigured"));
  });

  it("reports unsupported when the browser cannot do web push", async () => {
    getMessagingIfSupported.mockResolvedValue(null);
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("unsupported"));
  });

  it("tells iOS users in a browser tab to install the app first", async () => {
    mockUserAgent("Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari", "iPhone");
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("requires-install"));
  });

  it("allows push for an installed iOS app", async () => {
    mockUserAgent("Mozilla/5.0 (iPhone; CPU iPhone OS 17_0) Safari", "iPhone");
    mockStandalone(true);
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("default"));
  });

  it("surfaces an existing denial without prompting again", async () => {
    (globalThis.Notification as { permission: string }).permission = "denied";
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("denied"));
    expect(globalThis.Notification.requestPermission).not.toHaveBeenCalled();
  });

  it("reports enabled when permission was already granted", async () => {
    (globalThis.Notification as { permission: string }).permission = "granted";
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("enabled"));
  });

  it("keeps a stable device id across mounts", async () => {
    const useWebPush = await loadHook();

    const first = renderHook(() => useWebPush());
    await waitFor(() => expect(first.result.current.deviceId).toBeTruthy());

    const second = renderHook(() => useWebPush());
    await waitFor(() => expect(second.result.current.deviceId).toBeTruthy());

    expect(second.result.current.deviceId).toBe(first.result.current.deviceId);
  });

  it("surfaces a rejected background registration instead of claiming push is on", async () => {
    // Permission stays granted, so without this the UI reports notifications as
    // working while this device is registered to receive none.
    (globalThis.Notification as { permission: string }).permission = "granted";
    swRegistration = {};
    server.use(
      http.post("/api/devices", () => new HttpResponse(null, { status: 422 }))
    );

    const useWebPush = await loadHook();
    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("error"));
    expect(result.current.error).toBe(
      "This device could not be registered for notifications."
    );
  });

  it("surfaces the reason when firebase will not issue a token", async () => {
    (globalThis.Notification as { permission: string }).permission = "granted";
    swRegistration = {};
    getToken.mockRejectedValue(new Error("Invalid VAPID key."));

    const useWebPush = await loadHook();
    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(result.current.status).toBe("error"));
    expect(result.current.error).toBe("Invalid VAPID key.");
  });

  it("stays enabled when the background refresh succeeds", async () => {
    (globalThis.Notification as { permission: string }).permission = "granted";
    swRegistration = {};

    const useWebPush = await loadHook();
    const { result } = renderHook(() => useWebPush());

    await waitFor(() => expect(registrations).toBeGreaterThan(0));
    expect(result.current.status).toBe("enabled");
    expect(result.current.error).toBeNull();
  });

  it("records a denial when the user rejects the prompt", async () => {
    globalThis.Notification.requestPermission = vi
      .fn()
      .mockResolvedValue("denied");
    const useWebPush = await loadHook();

    const { result } = renderHook(() => useWebPush());
    await waitFor(() => expect(result.current.status).toBe("default"));

    await expect(result.current.enable()).resolves.toBe(false);
    await waitFor(() => expect(result.current.status).toBe("denied"));
  });
});
