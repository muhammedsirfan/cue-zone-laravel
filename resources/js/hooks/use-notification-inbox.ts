import { useCallback, useEffect, useRef, useState } from "react";
import {
  destroy as destroyNotification,
  index as inboxIndex,
  read as markRead,
} from "@/generated/routes/inbox";

const XSRF_COOKIE = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/u;

/** Refresh cadence while the tab is visible. */
const POLL_INTERVAL_MS = 60_000;

/**
 * Fired on `window` by anything that changes the inbox outside this hook (the
 * history page marking items read), so the bell badge catches up at once.
 */
export const INBOX_CHANGED_EVENT = "notifications:changed";

export type InboxNotification = {
  id: string;
  title: string;
  body: string;
  link: string | null;
  category: string | null;
  read_at: string | null;
  created_at: string | null;
};

export type NotificationInbox = {
  notifications: InboxNotification[];
  unread: number;
  unreadByCategory: Record<string, number>;
  loading: boolean;
  refresh: () => Promise<void>;
  markAsRead: (id: string) => Promise<void>;
  dismiss: (id: string) => Promise<void>;
};

function xsrfToken(): string | null {
  const match = document.cookie.match(XSRF_COOKIE);

  return match ? decodeURIComponent(match[1]) : null;
}

function send(url: string, method: string): Promise<Response> {
  const token = xsrfToken();

  return fetch(url, {
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      ...(token ? { "X-XSRF-TOKEN": token } : {}),
    },
    method,
  });
}

/** Marks one notification read on the server; the bell and history page share it. */
export async function markInboxItemRead(id: string): Promise<void> {
  await send(markRead.url({ notification: id }), "PATCH").catch(
    () => undefined
  );
}

/**
 * Mirrors the unread count onto the app icon, so an installed PWA shows a badge
 * on the dock or home screen without being open.
 *
 * Best-effort: Safari and Firefox do not implement it, and it throws outside a
 * secure context.
 */
function setAppBadge(unread: number): void {
  const badging = navigator as Navigator & {
    setAppBadge?: (count?: number) => Promise<void>;
    clearAppBadge?: () => Promise<void>;
  };

  try {
    if (unread > 0) {
      badging.setAppBadge?.(unread)?.catch(() => undefined);

      return;
    }

    badging.clearAppBadge?.()?.catch(() => undefined);
  } catch {
    // Unsupported or blocked; the in-app badge still shows the count.
  }
}

/**
 * The caller's in-app notifications, kept roughly current.
 *
 * Polled rather than broadcast: a campaign can write a row for every user at
 * once, and pushing that through the WebSocket server would multiply one send
 * by the size of the audience. Polling stops while the tab is hidden, and one
 * refresh happens on the way back, so a backgrounded tab costs nothing.
 *
 * `onNewUnread` fires when a refresh finds more unread than the last known
 * count. The first fetch only sets the baseline, and a local mark-read or
 * dismiss lowers it, so neither can be mistaken for an arrival.
 */
export function useNotificationInbox(
  category: string | null = null,
  onNewUnread?: () => void
): NotificationInbox {
  const [notifications, setNotifications] = useState<InboxNotification[]>([]);
  const [unread, setUnread] = useState(0);
  const [unreadByCategory, setUnreadByCategory] = useState<
    Record<string, number>
  >({});
  const [loading, setLoading] = useState(false);
  const notificationsRef = useRef(notifications);
  notificationsRef.current = notifications;
  const lastUnreadRef = useRef<number | null>(null);
  const requestRef = useRef(0);
  const onNewUnreadRef = useRef(onNewUnread);
  onNewUnreadRef.current = onNewUnread;

  const refresh = useCallback(async () => {
    requestRef.current += 1;
    const request = requestRef.current;
    setLoading(true);

    try {
      const response = await send(
        inboxIndex.url(category ? { query: { category } } : undefined),
        "GET"
      );

      if (!response.ok) {
        return;
      }

      const payload = (await response.json()) as {
        notifications: InboxNotification[];
        unread: number;
        unread_by_category: Record<string, number>;
      };

      // A slower, older response (say the previous category) must not
      // overwrite a newer one.
      if (request !== requestRef.current) {
        return;
      }

      const previous = lastUnreadRef.current;
      lastUnreadRef.current = payload.unread;

      if (previous !== null && payload.unread > previous) {
        onNewUnreadRef.current?.();
      }

      setNotifications(payload.notifications);
      setUnread(payload.unread);
      setUnreadByCategory(payload.unread_by_category);
      setAppBadge(payload.unread);
    } catch {
      // A failed poll leaves the previous list in place.
    } finally {
      if (request === requestRef.current) {
        setLoading(false);
      }
    }
  }, [category]);

  useEffect(() => {
    let timer: ReturnType<typeof setInterval> | undefined;

    const start = () => {
      timer ??= setInterval(refresh, POLL_INTERVAL_MS);
    };

    const stop = () => {
      if (timer) {
        clearInterval(timer);
        timer = undefined;
      }
    };

    const onVisibility = () => {
      if (document.visibilityState === "visible") {
        refresh();
        start();

        return;
      }

      stop();
    };

    onVisibility();
    document.addEventListener("visibilitychange", onVisibility);
    window.addEventListener(INBOX_CHANGED_EVENT, refresh);

    return () => {
      stop();
      document.removeEventListener("visibilitychange", onVisibility);
      window.removeEventListener(INBOX_CHANGED_EVENT, refresh);
    };
  }, [refresh]);

  const decrementCategory = useCallback((name: string | null) => {
    if (name === null) {
      return;
    }

    setUnreadByCategory((current) => ({
      ...current,
      [name]: Math.max(0, (current[name] ?? 0) - 1),
    }));
  }, []);

  const markAsRead = useCallback(
    async (id: string) => {
      // Updated locally first: the badge should clear on the click, not a
      // round-trip later.
      setNotifications((current) =>
        current.map((item) =>
          item.id === id && item.read_at === null
            ? { ...item, read_at: new Date().toISOString() }
            : item
        )
      );
      const target = notificationsRef.current.find((item) => item.id === id);
      if (target?.read_at === null) {
        decrementCategory(target.category);
      }
      setUnread((current) => {
        const next = Math.max(0, current - (target?.read_at === null ? 1 : 0));
        lastUnreadRef.current = next;
        setAppBadge(next);

        return next;
      });

      await markInboxItemRead(id);
    },
    [decrementCategory]
  );

  const dismiss = useCallback(
    async (id: string) => {
      const dismissed = notificationsRef.current.find((item) => item.id === id);
      if (dismissed?.read_at === null) {
        decrementCategory(dismissed.category);
      }
      setUnread((current) => {
        const next = Math.max(
          0,
          current - (dismissed?.read_at === null ? 1 : 0)
        );
        lastUnreadRef.current = next;
        setAppBadge(next);

        return next;
      });
      setNotifications((current) => current.filter((item) => item.id !== id));

      await send(destroyNotification.url({ notification: id }), "DELETE").catch(
        () => undefined
      );
    },
    [decrementCategory]
  );

  return {
    dismiss,
    loading,
    markAsRead,
    notifications,
    refresh,
    unread,
    unreadByCategory,
  };
}
