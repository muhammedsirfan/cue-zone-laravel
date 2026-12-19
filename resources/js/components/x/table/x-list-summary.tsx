import { Skeleton } from "@/components/shadcn/ui/skeleton";
import { XMetricStrip } from "@/components/x/page/x-metric-strip";
import { useNow } from "@/hooks/use-now";
import { formatRelative } from "@/lib/datetime";
import { useT } from "@/lib/i18n";

const MINUTE_MS = 60_000;

/** A figure as the server sends it (`DataTable::summary()`). */
export type ListSummaryFigure = {
  key: string;
  label: string;
  kind: "count" | "moment" | "money" | "average";
  value: number | string;
  of: number | null;
  of_hint?: string | null;
};

/** Groups the whole part of the server's decimal string by thousands, leaving the decimals as sent. */
function groupThousands(amount: string) {
  const [whole, decimals] = amount.split(".");
  const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/gu, ",");

  return decimals === undefined ? grouped : `${grouped}.${decimals}`;
}

function figureValue(
  figure: ListSummaryFigure,
  now: number,
  t: ReturnType<typeof useT>
) {
  if (figure.kind === "moment") {
    return formatRelative(String(figure.value), now, {
      days: t("ui.time.days_ago"),
      hours: t("ui.time.hours_ago"),
      justNow: t("ui.time.just_now"),
      minutes: t("ui.time.minutes_ago"),
    });
  }

  // A money figure arrives as the server's decimal string, never rebuilt from a number.
  if (figure.kind === "money") {
    return t("ui.list_summary.money", {
      amount: groupThousands(String(figure.value)),
    });
  }

  if (figure.kind === "average") {
    return Number(figure.value).toLocaleString(undefined, {
      maximumFractionDigits: 1,
      minimumFractionDigits: 1,
    });
  }

  return Number(figure.value).toLocaleString();
}

/**
 * The figures of the view the list shows, above its table. `undefined` is the deferred prop still loading; an
 * empty list is an empty view, which has no strip.
 */
export function XListSummary({ figures }: { figures?: ListSummaryFigure[] }) {
  const t = useT();
  const now = useNow(MINUTE_MS);

  if (figures === undefined) {
    return <Skeleton className="h-[4.5rem] w-full rounded-lg" />;
  }

  return (
    <XMetricStrip
      items={figures.map((figure) => ({
        hint:
          figure.of === null
            ? undefined
            : t(figure.of_hint ?? "ui.list_summary.of", {
                total: figure.of.toLocaleString(),
              }),
        label: figure.label,
        value: figureValue(figure, now, t),
      }))}
    />
  );
}
