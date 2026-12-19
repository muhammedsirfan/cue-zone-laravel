import { Link, router } from "@inertiajs/react";
import { Check } from "lucide-react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { NotificationCategorySelect } from "@/components/x/notifications/notification-category-select";
import { XPage } from "@/components/x/page/x-page";
import { readAll } from "@/generated/routes/inbox";
import { index as historyRoute } from "@/generated/routes/notifications";
import {
  INBOX_CHANGED_EVENT,
  markInboxItemRead,
} from "@/hooks/use-notification-inbox";
import { formatDateTime } from "@/lib/datetime";
import { useT } from "@/lib/i18n";

type HistoryItem = {
  id: string;
  title: string;
  body: string;
  link: string | null;
  category: string | null;
  read_at: string | null;
  created_at: string | null;
};

type PageLink = { url: string | null; label: string; active: boolean };

type Props = {
  category: string | null;
  notifications: {
    data: HistoryItem[];
    links: PageLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
  };
  unread: number;
  unreadByCategory: Record<string, number>;
};

/** Tells the bell to refetch, so its badge matches what this page just did. */
function announceChange() {
  window.dispatchEvent(new Event(INBOX_CHANGED_EVENT));
}

export default function NotificationHistory({
  category,
  notifications,
  unread,
  unreadByCategory,
}: Props) {
  const t = useT();
  const unreadInView = category ? (unreadByCategory[category] ?? 0) : unread;

  // A linked row navigates away, so only the button needs the page refreshed.
  const markRead = async (item: HistoryItem, reload: boolean) => {
    if (item.read_at !== null) {
      return;
    }

    await markInboxItemRead(item.id);
    announceChange();

    if (reload) {
      router.reload({ only: ["notifications", "unread", "unreadByCategory"] });
    }
  };

  const filter = (next: string | null) =>
    router.get(
      historyRoute(next ? { query: { category: next } } : undefined).url,
      {},
      { preserveScroll: true }
    );

  const markAllRead = () =>
    router.patch(readAll().url, category ? { category } : {}, {
      onSuccess: announceChange,
      preserveScroll: true,
    });

  return (
    <XPage
      actions={
        <div className="flex items-center gap-2">
          <NotificationCategorySelect
            category={category}
            onChange={filter}
            unreadByCategory={unreadByCategory}
          />
          {unreadInView > 0 ? (
            <Button
              onClick={markAllRead}
              size="sm"
              type="button"
              variant="outline"
            >
              <Check className="h-3.5 w-3.5" />
              {category
                ? t("ui.notifications.mark_category_read", {
                    category: t(`ui.notifications.category.${category}`),
                  })
                : t("ui.notifications.mark_all_read")}
            </Button>
          ) : null}
        </div>
      }
      back={false}
      description={t("ui.notifications.history_description")}
      heading={t("ui.notifications.history_title")}
      title={t("ui.notifications.history_title")}
    >
      {notifications.data.length === 0 ? (
        <p className="text-muted-foreground rounded-lg border p-8 text-center text-sm">
          {t("ui.notifications.empty")}
        </p>
      ) : (
        <ul className="divide-y rounded-lg border">
          {notifications.data.map((item) => (
            <li
              className={item.read_at === null ? "bg-muted/40" : undefined}
              key={item.id}
            >
              <div className="p-4">
                <div className="flex items-center gap-2">
                  {item.link ? (
                    <Link
                      className="text-sm font-medium hover:underline"
                      href={item.link}
                      onClick={() => markRead(item, false)}
                    >
                      {item.title}
                    </Link>
                  ) : (
                    <p className="text-sm font-medium">{item.title}</p>
                  )}
                  {item.category ? (
                    <Badge variant="outline">
                      {t(`ui.notifications.category.${item.category}`)}
                    </Badge>
                  ) : null}
                  {item.read_at === null ? (
                    <Badge variant="secondary">
                      {t("ui.notifications.unread")}
                    </Badge>
                  ) : null}
                </div>
                {item.body ? (
                  <p className="text-muted-foreground mt-1 text-sm">
                    {item.body}
                  </p>
                ) : null}
                <p className="text-muted-foreground mt-1 text-xs">
                  {formatDateTime(item.created_at)}
                </p>
                {item.read_at === null && !item.link ? (
                  <Button
                    className="mt-2"
                    onClick={() => markRead(item, true)}
                    size="sm"
                    type="button"
                    variant="outline"
                  >
                    {t("ui.notifications.mark_read")}
                  </Button>
                ) : null}
              </div>
            </li>
          ))}
        </ul>
      )}

      <nav
        aria-label={t("ui.notifications.pagination")}
        className="mt-4 flex justify-between"
      >
        {notifications.prev_page_url ? (
          <Link href={notifications.prev_page_url} prefetch>
            {t("ui.notifications.previous")}
          </Link>
        ) : (
          <span />
        )}
        {notifications.next_page_url ? (
          <Link href={notifications.next_page_url} prefetch>
            {t("ui.notifications.next")}
          </Link>
        ) : null}
      </nav>
    </XPage>
  );
}
