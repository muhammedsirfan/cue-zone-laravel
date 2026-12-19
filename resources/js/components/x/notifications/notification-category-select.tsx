import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/shadcn/ui/select";
import { useT } from "@/lib/i18n";

const ALL = "all";

/** Mirrors `NotificationCategoryEnum`; the server rejects anything else. */
export const NOTIFICATION_CATEGORIES = [
  "security",
  "account",
  "service",
  "marketing",
] as const;

type NotificationCategorySelectProps = {
  category: string | null;
  onChange: (category: string | null) => void;
  unreadByCategory: Record<string, number>;
  className?: string;
};

/** "All" plus one entry per category, each carrying its unread count. */
export function NotificationCategorySelect({
  category,
  className,
  onChange,
  unreadByCategory,
}: NotificationCategorySelectProps) {
  const t = useT();

  const label = (name: string) => {
    const text = t(`ui.notifications.category.${name}`);
    const unread = unreadByCategory[name] ?? 0;

    return unread > 0 ? `${text} (${unread})` : text;
  };

  const items = {
    [ALL]: t("ui.notifications.all"),
    ...Object.fromEntries(
      NOTIFICATION_CATEGORIES.map((name) => [name, label(name)])
    ),
  };

  return (
    <Select
      items={items}
      onValueChange={(value) => onChange(value === ALL ? null : value)}
      value={category ?? ALL}
    >
      <SelectTrigger
        aria-label={t("ui.notifications.filter")}
        className={className}
        size="sm"
      >
        <SelectValue />
      </SelectTrigger>
      <SelectContent>
        {Object.entries(items).map(([value, text]) => (
          <SelectItem key={value} value={value}>
            {text}
          </SelectItem>
        ))}
      </SelectContent>
    </Select>
  );
}
