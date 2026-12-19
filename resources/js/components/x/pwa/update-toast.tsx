import { useEffect, useRef } from "react";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { useServiceWorker } from "@/hooks/use-service-worker";
import { toast } from "@/lib/toast";

const TOAST_ID = "pwa-update";

function Watcher() {
  const { applyUpdate, updateAvailable } = useServiceWorker();
  const announced = useRef(false);

  useEffect(() => {
    if (!updateAvailable || announced.current) {
      return;
    }

    announced.current = true;

    // Otherwise the cached shell serves the old build until every tab is closed.
    toast.info("A new version is available.", {
      action: {
        keepOpen: true,
        label: "Reload",
        onClick: applyUpdate,
      },
      id: TOAST_ID,
      timeout: 0,
    });
  }, [updateAvailable, applyUpdate]);

  return null;
}

/**
 * Offers a reload when a newer build's service worker is waiting to take over.
 */
export function PwaUpdateToast() {
  return useHasMounted() ? <Watcher /> : null;
}
