import { version as FIREBASE_SDK_VERSION } from "firebase/package.json";
import { useCallback, useEffect, useState } from "react";
import { firebaseConfig, isFirebaseConfigured } from "@/lib/firebase";

const SW_PATH = "/sw.js";

export type ServiceWorkerState = {
  /** A newer worker is installed and waiting to take over. */
  updateAvailable: boolean;
  registration: ServiceWorkerRegistration | null;
  supported: boolean;
  /** Activate the waiting worker and reload onto the new build. */
  applyUpdate: () => void;
};

/**
 * The worker is a static file Vite never processes, so it cannot read
 * `import.meta.env`. Its config is handed over as a query string instead.
 */
function serviceWorkerUrl(): string {
  if (!isFirebaseConfigured()) {
    return SW_PATH;
  }

  const params = new URLSearchParams({
    apiKey: firebaseConfig.apiKey,
    appId: firebaseConfig.appId,
    authDomain: firebaseConfig.authDomain,
    messagingSenderId: firebaseConfig.messagingSenderId,
    projectId: firebaseConfig.projectId,
    sdk: FIREBASE_SDK_VERSION,
    storageBucket: firebaseConfig.storageBucket,
  });

  return `${SW_PATH}?${params.toString()}`;
}

function isSupported(): boolean {
  return (
    typeof window !== "undefined" &&
    "serviceWorker" in navigator &&
    window.isSecureContext
  );
}

/**
 * Registers the app's single service worker (PWA cache + background push) and
 * reports when a new build is waiting, so the user can be offered a reload.
 */
export function useServiceWorker(): ServiceWorkerState {
  const [registration, setRegistration] =
    useState<ServiceWorkerRegistration | null>(null);
  const [updateAvailable, setUpdateAvailable] = useState(false);
  const [supported, setSupported] = useState(false);

  useEffect(() => {
    if (!isSupported()) {
      return;
    }

    setSupported(true);

    let cancelled = false;

    const watchForUpdate = (reg: ServiceWorkerRegistration) => {
      if (reg.waiting) {
        setUpdateAvailable(true);
      }

      reg.addEventListener("updatefound", () => {
        const { installing } = reg;

        if (!installing) {
          return;
        }

        installing.addEventListener("statechange", () => {
          // Reaching "installed" while another worker controls the page means
          // a new build is waiting its turn.
          if (
            installing.state === "installed" &&
            navigator.serviceWorker.controller
          ) {
            setUpdateAvailable(true);
          }
        });
      });
    };

    navigator.serviceWorker
      .register(serviceWorkerUrl(), { scope: "/" })
      .then((reg) => {
        if (cancelled) {
          return;
        }

        setRegistration(reg);
        watchForUpdate(reg);
      })
      // Not fatal: the app just loses offline support and push.
      .catch(() => undefined);

    return () => {
      cancelled = true;
    };
  }, []);

  const applyUpdate = useCallback(() => {
    const waiting = registration?.waiting;

    if (!waiting) {
      return;
    }

    // skipWaiting() triggers controllerchange, which reloads onto the new build.
    waiting.postMessage({ type: "SKIP_WAITING" });

    navigator.serviceWorker.addEventListener(
      "controllerchange",
      () => window.location.reload(),
      { once: true }
    );
  }, [registration]);

  return { applyUpdate, registration, supported, updateAvailable };
}
