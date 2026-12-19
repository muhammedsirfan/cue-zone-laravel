import { useFlashToast } from "@/hooks/use-flash-toast";
import { useTransportToast } from "@/hooks/use-transport-toast";

/**
 * Subscribes the app-level toast sources to the toast manager.
 *
 * These listeners used to live inside the `Toaster` wrapper, which forced a
 * local fork of a registry component. `ui/toast.tsx` is now stock, and this
 * renders alongside it purely to own the subscriptions:
 *
 * - `useFlashToast` — Laravel's `Toast::success(...)` arriving as an Inertia flash.
 * - `useTransportToast` — network / non-Inertia-response failures.
 */
export function ToastBridge() {
  useFlashToast();
  useTransportToast();

  return null;
}
