import { router, usePage } from "@inertiajs/react";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { INBOX_CHANGED_EVENT } from "@/hooks/use-notification-inbox";
import { useNotificationSound } from "@/hooks/use-notification-sound";
import { useUserNotification } from "@/hooks/use-realtime";
import { useT } from "@/lib/i18n";
import { toast } from "@/lib/toast";
import type { SharedData } from "@/types";

type NotificationPayload = {
  status: "success" | "failed";
  message: string;
  /** A URL rather than a callback, since a payload cannot carry one. */
  action?: {
    label: string;
    url: string;
  };
};

/**
 * Notification types this listener surfaces, matching each notification's
 * `broadcastType()` on the server. Add new ones here as they are created.
 */
const TOASTED_NOTIFICATIONS = ["BackupCompleted", "CampaignCompleted"];

type InboxPayload = {
  title: string;
  body?: string;
  link?: string | null;
};

function Subscription() {
  const t = useT();
  const { play } = useNotificationSound();

  useUserNotification<NotificationPayload>((notification) => {
    const { action } = notification;

    toast[notification.status === "success" ? "success" : "error"](
      notification.message,
      action
        ? {
            action: {
              label: action.label,
              onClick: () => router.visit(action.url),
            },
          }
        : undefined
    );
    play();
  }, TOASTED_NOTIFICATIONS);

  useUserNotification<InboxPayload>(({ body, link, title }) => {
    toast.info(title, {
      description: body,
      id: `notice:${title}:${body}`,
      ...(link
        ? {
            action: {
              label: t("ui.notifications_toast.view"),
              onClick: () => router.visit(link),
            },
          }
        : {}),
    });
    play();
    // The bell would otherwise wait for its next poll to show the new item.
    window.dispatchEvent(new Event(INBOX_CHANGED_EVENT));
  }, "InboxNotification");

  return null;
}

/**
 * Surfaces broadcast notifications addressed to the current user as toasts,
 * from anywhere in the authenticated app.
 *
 * Mount-gated (the Echo hooks connect during render) and auth-gated (the
 * private channel is `App.Models.User.{id}`, so there is nothing to subscribe
 * to without a signed-in user).
 */
export function UserNotificationListener() {
  const mounted = useHasMounted();
  const { auth } = usePage<SharedData>().props;

  return mounted && auth.user ? <Subscription /> : null;
}
