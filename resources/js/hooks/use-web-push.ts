import { nanoid } from "nanoid";
import { useCallback, useEffect, useRef, useState } from "react";
import {
  register as registerDevice,
  unregister as unregisterDevice,
} from "@/generated/routes/devices";
import {
  getMessagingIfSupported,
  isFirebaseConfigured,
  vapidKey,
} from "@/lib/firebase";
import { useServiceWorker } from "./use-service-worker";

const DEVICE_ID_KEY = "push:device-id";

// Hoisted so they are compiled once rather than on every call.
const XSRF_COOKIE = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/u;
const IOS_DEVICE = /iPad|iPhone|iPod/u;

/** Checked in order; the first match wins, so Edge beats Chrome. */
const BROWSERS: [RegExp, string][] = [
  [/Edg\//u, "Edge"],
  [/OPR\//u, "Opera"],
  [/Chrome\//u, "Chrome"],
  [/Firefox\//u, "Firefox"],
  [/Safari\//u, "Safari"],
];

const OPERATING_SYSTEMS: [RegExp, string][] = [
  [/Windows/u, "Windows"],
  [/Android/u, "Android"],
  [/Mac OS X/u, "macOS"],
  [/Linux/u, "Linux"],
];

export type WebPushStatus =
  /** Still working out what this browser can do. */
  | "checking"
  /** This browser cannot do web push at all. */
  | "unsupported"
  /** Supported, but the app has no Firebase config. */
  | "unconfigured"
  /** iOS only shows push to an installed home-screen app. */
  | "requires-install"
  /** Never asked. */
  | "default"
  /** Blocked. Browsers never re-prompt, so the user must change site settings. */
  | "denied"
  /** Granted and this device is registered. */
  | "enabled"
  | "registering"
  | "error";

export type UseWebPush = {
  status: WebPushStatus;
  deviceId: string | null;
  error: string | null;
  /** iOS only exposes push to an installed home-screen app. */
  isIos: boolean;
  enable: () => Promise<boolean>;
  disable: () => Promise<void>;
};

function readStorage(key: string): string | null {
  try {
    return window.localStorage.getItem(key);
  } catch {
    // Private windows and blocked site data both throw here.
    return null;
  }
}

function writeStorage(key: string, value: string): void {
  try {
    window.localStorage.setItem(key, value);
  } catch {
    // Non-fatal: the device re-registers under a new id next time.
  }
}

/**
 * A stable identifier for this browser profile. The FCM token rotates; this
 * does not, so the server upserts a single row per installation.
 */
function deviceIdentifier(): string {
  const existing = readStorage(DEVICE_ID_KEY);

  if (existing) {
    return existing;
  }

  const created = nanoid();
  writeStorage(DEVICE_ID_KEY, created);

  return created;
}

function isIos(): boolean {
  return (
    IOS_DEVICE.test(navigator.userAgent) ||
    // iPadOS reports as a Mac, but a touch-capable one.
    (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1)
  );
}

function matchFirst(
  candidates: [RegExp, string][],
  subject: string,
  fallback: string
): string {
  for (const [pattern, label] of candidates) {
    if (pattern.test(subject)) {
      return label;
    }
  }

  return fallback;
}

/**
 * Work out what this browser can do, in the order the answers matter.
 */
async function resolveCapability(): Promise<WebPushStatus> {
  if (!isFirebaseConfigured()) {
    return "unconfigured";
  }

  // iOS exposes the Push API only to an installed app, so a plain Safari tab is
  // told that rather than shown a toggle that would do nothing.
  if (isIos() && !isStandalone()) {
    return "requires-install";
  }

  if (!(await getMessagingIfSupported())) {
    return "unsupported";
  }

  return permissionStatus();
}

/** Maps the browser's permission value onto our own status vocabulary. */
function permissionStatus(): WebPushStatus {
  if (Notification.permission === "granted") {
    return "enabled";
  }

  return Notification.permission === "denied" ? "denied" : "default";
}

function isStandalone(): boolean {
  return (
    window.matchMedia("(display-mode: standalone)").matches ||
    // Safari's non-standard flag, still the only signal on iOS.
    (window.navigator as { standalone?: boolean }).standalone === true
  );
}

/** A readable device label, e.g. "Chrome on macOS". */
function describeDevice(): { browser: string; deviceName: string; os: string } {
  const ua = navigator.userAgent;

  const browser = matchFirst(BROWSERS, ua, "Browser");
  // iOS is checked separately because iPadOS masquerades as macOS.
  const os = isIos() ? "iOS" : matchFirst(OPERATING_SYSTEMS, ua, "Unknown");

  return { browser, deviceName: `${browser} on ${os}`, os };
}

/**
 * These device endpoints are plain JSON rather than Inertia visits, so the
 * XSRF-TOKEN cookie has to be echoed back as a header here.
 */
function xsrfToken(): string | null {
  const match = document.cookie.match(XSRF_COOKIE);

  return match ? decodeURIComponent(match[1]) : null;
}

function postJson(url: string, body: unknown, method = "POST") {
  const token = xsrfToken();

  return fetch(url, {
    body: JSON.stringify(body),
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-Requested-With": "XMLHttpRequest",
      ...(token ? { "X-XSRF-TOKEN": token } : {}),
    },
    method,
  });
}

/**
 * Browser push permission and device registration. Every browser API is touched
 * inside effects, and the Firebase SDK is imported dynamically, so this is safe
 * to mount under SSR and in browsers without push support.
 */
export function useWebPush(): UseWebPush {
  const { registration } = useServiceWorker();
  const [status, setStatus] = useState<WebPushStatus>("checking");
  const [error, setError] = useState<string | null>(null);
  const deviceId = useRef<string | null>(null);
  const refreshed = useRef(false);

  useEffect(() => {
    let cancelled = false;

    const resolve = async () => {
      if (typeof window === "undefined") {
        return;
      }

      deviceId.current = deviceIdentifier();

      const capability = await resolveCapability();

      if (!cancelled) {
        setStatus(capability);
      }
    };

    resolve();

    // Permission can be revoked from the browser's site settings while the page
    // stays open, and nothing notifies the page when it happens. Without this
    // re-check the UI keeps reporting push as enabled until a reload.
    const onVisible = () => {
      if (document.visibilityState === "visible") {
        resolve();
      }
    };

    document.addEventListener("visibilitychange", onVisible);
    window.addEventListener("focus", onVisible);

    return () => {
      cancelled = true;
      document.removeEventListener("visibilitychange", onVisible);
      window.removeEventListener("focus", onVisible);
    };
  }, []);

  const registerToken = useCallback(async (): Promise<boolean> => {
    const messaging = await getMessagingIfSupported();

    if (!(messaging && registration)) {
      return false;
    }

    const { getToken } = await import("firebase/messaging");

    // Our single worker lives at /sw.js, not the SDK's default path.
    const token = await getToken(messaging, {
      serviceWorkerRegistration: registration,
      vapidKey,
    });

    if (!token) {
      return false;
    }

    const { browser, deviceName, os } = describeDevice();

    const response = await postJson(registerDevice.url(), {
      browser,
      device_id: deviceId.current,
      device_name: deviceName,
      locale: navigator.language,
      os_version: os,
      platform: "web",
      timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      token,
      // No topics: the server derives them from the owner's preferences, so a
      // device cannot subscribe itself to a category its owner has left.
    });

    return response.ok;
  }, [registration]);

  /**
   * The v9 SDK dropped onTokenRefresh, so fetch the token on each boot and
   * re-post it. The endpoint upserts on device_id, so this is idempotent.
   *
   * A failure here is surfaced rather than swallowed: the browser still reports
   * permission as granted, so without this the UI claims notifications are on
   * while the device is not actually registered to receive any.
   */
  useEffect(() => {
    if (status !== "enabled" || !registration || refreshed.current) {
      return;
    }

    refreshed.current = true;

    registerToken()
      .then((registered) => {
        if (!registered) {
          setStatus("error");
          setError("This device could not be registered for notifications.");
        }
      })
      .catch((cause: unknown) => {
        setStatus("error");
        setError(
          cause instanceof Error ? cause.message : "Something went wrong."
        );
      });
  }, [status, registration, registerToken]);

  const enable = useCallback(async (): Promise<boolean> => {
    setError(null);

    try {
      const permission = await Notification.requestPermission();

      if (permission !== "granted") {
        // A denial is permanent from the page's side — never re-prompt.
        setStatus(permission === "denied" ? "denied" : "default");

        return false;
      }

      setStatus("registering");

      if (await registerToken()) {
        setStatus("enabled");

        return true;
      }

      setStatus("error");
      setError("Could not retrieve a notification token from Firebase.");

      return false;
    } catch (cause) {
      setStatus("error");
      setError(
        cause instanceof Error ? cause.message : "Something went wrong."
      );

      return false;
    }
  }, [registerToken]);

  const disable = useCallback(async (): Promise<void> => {
    try {
      const messaging = await getMessagingIfSupported();

      if (messaging) {
        const { deleteToken } = await import("firebase/messaging");
        await deleteToken(messaging);
      }

      await postJson(
        unregisterDevice.url(),
        { device_id: deviceId.current },
        "DELETE"
      );
    } catch {
      // Best effort: a failure just leaves the token for the send path to retire.
    }

    setStatus("default");
  }, []);

  return {
    deviceId: deviceId.current,
    disable,
    enable,
    error,
    // Recomputed rather than stored: it cannot change for a given device, and a
    // state slot would only add a render.
    isIos: typeof navigator === "undefined" ? false : isIos(),
    status,
  };
}
