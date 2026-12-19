import { router } from "@inertiajs/react";
import { useEffect } from "react";
import { isConfirmRequest } from "@/components/x/auth/password-confirm";
import { toast } from "@/lib/toast";

const NETWORK_TOAST_ID = "inertia-network-error";

/**
 * Surfaces transport-level failures that never reach a page's error bag:
 * `networkError` (the request never completed) and `httpException` (the server
 * answered with something that is not a valid Inertia response).
 *
 * The styled error pages and the 419 redirect in `FoundationServiceProvider::configureInertia()`
 * already cover the common cases, so this catches
 * the unhandled tail. Neither listener returns `false`, so Inertia's own handling
 * still runs on top.
 */
export function useTransportToast(): void {
  useEffect(() => {
    const offNetworkError = router.on("networkError", () => {
      // A single id, so a burst of failed requests collapses into one toast.
      toast.error("Connection lost. Check your network and try again.", {
        action: { label: "Retry", onClick: () => router.reload() },
        id: NETWORK_TOAST_ID,
      });
    });

    const offHttpException = router.on("httpException", (event) => {
      // A stale password confirmation is answered by the password dialog, not an error.
      if (event.detail.response && isConfirmRequest(event.detail.response)) {
        return;
      }

      const status = event.detail.response?.status;

      toast.error(
        status
          ? `Something went wrong (${status}). Please try again.`
          : "Something went wrong. Please try again."
      );
    });

    return () => {
      offNetworkError();
      offHttpException();
    };
  }, []);
}
