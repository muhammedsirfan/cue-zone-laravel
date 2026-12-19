import { useCallback, useEffect, useState, useSyncExternalStore } from "react";
import {
  getInstallPrompt,
  requestInstall,
  subscribeToInstallPrompt,
} from "@/lib/install-prompt";

const IOS_DEVICE = /iPad|iPhone|iPod/u;

export type UseInstallPrompt = {
  /** A prompt is available right now. */
  canInstall: boolean;
  /** Already running as an installed app. */
  installed: boolean;
  /** iOS installs manually via Share › Add to Home Screen. */
  isIos: boolean;
  promptInstall: () => Promise<"accepted" | "dismissed" | "unavailable">;
};

function detectStandalone(): boolean {
  if (typeof window === "undefined") {
    return false;
  }

  return (
    window.matchMedia("(display-mode: standalone)").matches ||
    (window.navigator as { standalone?: boolean }).standalone === true
  );
}

function detectIos(): boolean {
  if (typeof navigator === "undefined") {
    return false;
  }

  return (
    IOS_DEVICE.test(navigator.userAgent) ||
    (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1)
  );
}

/** The event is captured before hydration, so there is none to report on SSR. */
const noPromptOnServer = () => null;

/**
 * Drives the "Install app" affordance. iOS has no programmatic install, so
 * `isIos` lets callers render the manual Share › Add to Home Screen steps.
 *
 * The `beforeinstallprompt` event itself is held by `@/lib/install-prompt`,
 * which starts listening at import time — this hook only subscribes to it.
 */
export function useInstallPrompt(): UseInstallPrompt {
  const deferred = useSyncExternalStore(
    subscribeToInstallPrompt,
    getInstallPrompt,
    noPromptOnServer
  );
  const [installed, setInstalled] = useState(false);
  const [isIos, setIsIos] = useState(false);

  useEffect(() => {
    setInstalled(detectStandalone());
    setIsIos(detectIos());

    const onInstalled = () => setInstalled(true);

    window.addEventListener("appinstalled", onInstalled);

    return () => window.removeEventListener("appinstalled", onInstalled);
  }, []);

  const promptInstall = useCallback(() => requestInstall(), []);

  return {
    canInstall: deferred !== null && !installed,
    installed,
    isIos,
    promptInstall,
  };
}
