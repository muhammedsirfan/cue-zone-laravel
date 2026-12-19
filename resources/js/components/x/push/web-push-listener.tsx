import { router, usePage } from "@inertiajs/react";
import { useEffect, useRef } from "react";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { useNotificationSound } from "@/hooks/use-notification-sound";
import { useServiceWorker } from "@/hooks/use-service-worker";
import { getMessagingIfSupported } from "@/lib/firebase";
import { useT } from "@/lib/i18n";
import { toast } from "@/lib/toast";
import type { SharedData } from "@/types";

/**
 * Mirrors the options in `public/sw.js`; keep the two in step.
 *
 * Values are optional: an FCM data payload only carries the keys the sender
 * actually set, so every read here needs its own fallback.
 */
function notificationOptions(
  data: Record<string, string | undefined>
): NotificationOptions {
  // Sent as "1"/"0": every FCM data value is a string on the wire.
  const sound = data.sound !== "0";

  return {
    badge: "/icons/badge-72.png",
    body: data.body ?? "",
    data: { link: data.link ?? "/" },
    icon: data.image || "/icons/icon-192.png",
    renotify: sound,
    silent: !sound,
    tag: data.tag || "notification",
  } as NotificationOptions;
}

/**
 * Surfaces pushes that arrive while the app counts as foreground.
 *
 * Firebase routes a message to `onMessage` — never to the worker's
 * `onBackgroundMessage` — whenever ANY client window is `visible`. That covers
 * two quite different situations: the user is reading this tab, or the tab is
 * merely on screen while they work in another application. A toast is right for
 * the first and useless for the second, so an unfocused window gets a real
 * system notification instead, which is what the worker would have shown.
 */
function Subscription() {
  const { registration } = useServiceWorker();
  const t = useT();
  const tRef = useRef(t);
  tRef.current = t;
  const { play } = useNotificationSound();

  useEffect(() => {
    let unsubscribe: (() => void) | undefined;
    let cancelled = false;

    (async () => {
      const messaging = await getMessagingIfSupported();

      if (!messaging || cancelled || Notification.permission !== "granted") {
        return;
      }

      const { onMessage } = await import("firebase/messaging");

      unsubscribe = onMessage(messaging, (payload) => {
        const data = payload.data ?? {};

        if (!data.title) {
          return;
        }

        if (!document.hasFocus() && registration) {
          registration.showNotification(data.title, notificationOptions(data));

          return;
        }

        toast.info(data.title, {
          description: data.body,
          id: `notice:${data.title}:${data.body}`,
          ...(data.link
            ? {
                action: {
                  label: tRef.current("ui.notifications_toast.view"),
                  onClick: () => router.visit(data.link as string),
                },
              }
            : {}),
        });

        if (data.sound !== "0") {
          play();
        }
      });
    })();

    return () => {
      cancelled = true;
      unsubscribe?.();
    };
  }, [registration, play]);

  return null;
}

/**
 * Mount-gated (the SDK touches browser APIs) and auth-gated.
 */
export function WebPushListener() {
  const mounted = useHasMounted();
  const { auth } = usePage<SharedData>().props;

  return mounted && auth.user ? <Subscription /> : null;
}
