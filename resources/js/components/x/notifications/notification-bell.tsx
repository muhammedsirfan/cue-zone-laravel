import { Link, router } from "@inertiajs/react";
import { Bell, Check, Volume2, VolumeX, X } from "lucide-react";
import { useState } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Popover,
  PopoverContent,
  PopoverTrigger,
} from "@/components/shadcn/ui/popover";
import { readAll as markAllReadRoute } from "@/generated/routes/inbox";
import { index as historyRoute } from "@/generated/routes/notifications";
import { useHasMounted } from "@/hooks/use-has-mounted";
import {
  type InboxNotification,
  useNotificationInbox,
} from "@/hooks/use-notification-inbox";
import { useNotificationSound } from "@/hooks/use-notification-sound";
import { formatDateTime } from "@/lib/datetime";
import { useT } from "@/lib/i18n";
import { NotificationCategorySelect } from "./notification-category-select";

/** Anything past this is shown as "99+" rather than widening the badge. */
const BADGE_CAP = 99;

function Row({
  notification,
  onDismiss,
  onOpen,
}: {
  notification: InboxNotification;
  onDismiss: (id: string) => void;
  onOpen: (notification: InboxNotification) => void;
}) {
  const t = useT();
  const unread = notification.read_at === null;

  return (
    <li
      className={
        unread ? "bg-muted/40 border-b last:border-0" : "border-b last:border-0"
      }
    >
      <div className="flex items-start gap-2 p-3">
        <button
          className="min-w-0 flex-1 text-start"
          onClick={() => onOpen(notification)}
          type="button"
        >
          <p className="text-sm font-medium">{notification.title}</p>
          {notification.body ? (
            <p className="text-muted-foreground mt-0.5 line-clamp-2 text-sm">
              {notification.body}
            </p>
          ) : null}
          <p className="text-muted-foreground mt-1 text-xs">
            {formatDateTime(notification.created_at)}
          </p>
        </button>

        <Button
          aria-label={t("ui.notifications.dismiss", {
            title: notification.title,
          })}
          className="h-7 w-7 shrink-0"
          onClick={() => onDismiss(notification.id)}
          size="icon"
          type="button"
          variant="ghost"
        >
          <X className="h-3.5 w-3.5" />
        </Button>
      </div>
    </li>
  );
}

function Inbox() {
  const t = useT();
  const [category, setCategory] = useState<string | null>(null);
  const { muted, play, setMuted } = useNotificationSound();
  const {
    dismiss,
    loading,
    markAsRead,
    notifications,
    refresh,
    unread,
    unreadByCategory,
  } = useNotificationInbox(category, play);
  const unreadInView = category ? (unreadByCategory[category] ?? 0) : unread;

  const open = (notification: InboxNotification) => {
    if (notification.read_at === null) {
      markAsRead(notification.id);
    }

    if (notification.link) {
      router.visit(notification.link);
    }
  };

  const markAllRead = () => {
    router.patch(markAllReadRoute().url, category ? { category } : {}, {
      onSuccess: () => refresh(),
      preserveScroll: true,
    });
  };

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button
            aria-label={
              unread > 0
                ? t("ui.notifications.bell_label_unread", { count: unread })
                : t("ui.notifications.bell_label")
            }
            className="relative max-sm:size-10"
            size="icon"
            variant="ghost"
          />
        }
      >
        <Bell className="h-5 w-5" />
        {unread > 0 ? (
          <Badge
            className="absolute -end-1 -top-1 h-5 min-w-5 justify-center rounded-full px-1 text-[10px] tabular-nums"
            variant="destructive"
          >
            {unread > BADGE_CAP ? `${BADGE_CAP}+` : String(unread)}
          </Badge>
        ) : null}
      </PopoverTrigger>

      <PopoverContent align="end" className="w-80 p-0">
        <div className="flex items-center justify-between gap-2 border-b p-3">
          <NotificationCategorySelect
            category={category}
            onChange={setCategory}
            unreadByCategory={unreadByCategory}
          />
          <Button
            aria-label={t("ui.notifications.mute")}
            aria-pressed={muted}
            className="h-7 w-7 shrink-0"
            onClick={() => setMuted(!muted)}
            size="icon"
            type="button"
            variant="ghost"
          >
            {muted ? (
              <VolumeX className="h-4 w-4" />
            ) : (
              <Volume2 className="h-4 w-4" />
            )}
          </Button>
        </div>

        {unreadInView > 0 ? (
          <div className="flex justify-end border-b px-3 py-1.5">
            <Button
              className="h-7 gap-1 px-2 text-xs"
              onClick={markAllRead}
              size="sm"
              type="button"
              variant="ghost"
            >
              <Check className="h-3.5 w-3.5" />
              {category
                ? t("ui.notifications.mark_category_read", {
                    category: t(`ui.notifications.category.${category}`),
                  })
                : t("ui.notifications.mark_all_read")}
            </Button>
          </div>
        ) : null}

        {notifications.length === 0 ? (
          <p className="text-muted-foreground p-6 text-center text-sm">
            {loading
              ? t("ui.notifications.loading")
              : t("ui.notifications.empty")}
          </p>
        ) : (
          <div
            className="max-h-[min(24rem,60vh)] overflow-y-auto"
            data-testid="notification-list"
          >
            <ul>
              {notifications.map((notification) => (
                <Row
                  key={notification.id}
                  notification={notification}
                  onDismiss={dismiss}
                  onOpen={open}
                />
              ))}
            </ul>
          </div>
        )}

        <div className="border-t p-2 text-center">
          <Link
            className="text-sm underline-offset-4 hover:underline"
            href={
              historyRoute(category ? { query: { category } } : undefined).url
            }
          >
            {t("ui.notifications.view_all")}
          </Link>
        </div>
      </PopoverContent>
    </Popover>
  );
}

/**
 * The in-app notification list — the only channel a user can catch up on, since
 * a push or an email they missed is simply gone.
 *
 * Mount-gated: the hook polls and touches `document`, so it must not run during
 * SSR.
 */
export function NotificationBell() {
  return useHasMounted() ? <Inbox /> : null;
}
