import { Loader2, Users } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { useDebouncedCallback } from "use-debounce";
import { preview as previewRoute } from "@/generated/routes/admin/notifications";
import { useT } from "@/lib/i18n";
import { SmsEstimate, type SmsEstimateData } from "./sms-estimate";

const XSRF_COOKIE = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/u;

export type PreviewResponse = {
  countable: boolean;
  /** Reach per channel, keyed by channel value. */
  channels: Record<string, number>;
  users: number | null;
  /** Recipients and segments for the SMS channel; null when it is not chosen. */
  sms?: SmsEstimateData | null;
};

type ChannelOption = { label: string; value: string };

type AudiencePreviewProps = {
  audience: string;
  body: string;
  category: string;
  channels: string[];
  filters: Record<string, unknown>;
  scheduledAt: string | null;
  smsBody: string;
};

/** What the server needs for the preview, in the shape its validator reads. */
function previewPayload(props: AudiencePreviewProps) {
  return {
    audience: props.audience,
    body: props.body,
    category: props.category,
    channels: props.channels,
    content: { sms: { body: props.smsBody || null } },
    filters: props.filters,
    schedule: props.scheduledAt !== null,
    scheduled_at: props.scheduledAt,
  };
}

type AudiencePreviewComponentProps = AudiencePreviewProps & {
  onResult: (result: PreviewResponse | null) => void;
  options: { channels: ChannelOption[] };
};

function xsrfToken(): string | null {
  const match = document.cookie.match(XSRF_COOKIE);

  return match ? decodeURIComponent(match[1]) : null;
}

/** The match count in the locale's plural form, falling back to `other` when a form is not translated. */
function matchesText(t: ReturnType<typeof useT>, count: number) {
  const form = new Intl.PluralRules(
    document.documentElement.lang || "en"
  ).select(count);
  const key = `ui.campaigns.preview.matches.${form}`;
  const text = t(key, { count });

  return text === key
    ? t("ui.campaigns.preview.matches.other", { count })
    : text;
}

/**
 * Live count of who a campaign will reach, resolved server-side by the same code
 * the send job uses.
 */
function renderSummary(
  t: ReturnType<typeof useT>,
  loading: boolean,
  result: PreviewResponse | null,
  channelOptions: ChannelOption[]
) {
  if (loading && result === null) {
    return (
      <span className="text-muted-foreground flex items-center gap-2">
        <Loader2 className="h-3.5 w-3.5 animate-spin" />
        {t("ui.campaigns.preview.working")}
      </span>
    );
  }

  if (result?.countable === false) {
    return (
      <span className="text-muted-foreground">
        {t("ui.campaigns.preview.uncountable")}
      </span>
    );
  }

  const users = result?.users ?? 0;
  const reach = result?.channels ?? {};
  const entries = Object.entries(reach);
  const total = entries.reduce((sum, [, count]) => sum + count, 0);

  // Per channel, because the totals genuinely differ: a user with no registered
  // device is reachable by email but not by push. One combined number here is
  // what makes "why did only a third get it?" a support question.
  return (
    <span>
      {matchesText(t, users)}
      {entries.length > 0 && (
        <>
          {" · "}
          {entries.map(([channel, count], index) => (
            <span key={channel}>
              {index > 0 && " · "}
              <strong className="tabular-nums">{count}</strong>{" "}
              {(
                channelOptions.find((option) => option.value === channel)
                  ?.label ?? channel
              ).toLowerCase()}
            </span>
          ))}
        </>
      )}
      {total === 0 && (
        <span className="text-muted-foreground">
          {" "}
          {t("ui.campaigns.preview.nobody_reachable")}
        </span>
      )}
    </span>
  );
}

export function AudiencePreview({
  audience,
  body,
  category,
  channels,
  filters,
  onResult,
  options,
  scheduledAt,
  smsBody,
}: AudiencePreviewComponentProps) {
  const t = useT();
  const [result, setResult] = useState<PreviewResponse | null>(null);
  const [loading, setLoading] = useState(false);
  const controller = useRef<AbortController | null>(null);

  const request = useDebouncedCallback(
    async (payload: AudiencePreviewProps) => {
      controller.current?.abort();
      const next = new AbortController();
      controller.current = next;

      setLoading(true);

      try {
        const token = xsrfToken();

        const response = await fetch(previewRoute.url(), {
          body: JSON.stringify(previewPayload(payload)),
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            ...(token ? { "X-XSRF-TOKEN": token } : {}),
          },
          method: "POST",
          signal: next.signal,
        });

        if (response.ok) {
          const parsed = (await response.json()) as PreviewResponse;

          setResult(parsed);
          onResult(parsed);
        } else {
          onResult(null);
        }
      } catch {
        // The panel keeps its last count, but the form must not quote it.
        onResult(null);
      } finally {
        setLoading(false);
      }
    },
    400
  );

  // Serialised so an inline array literal does not retrigger on every render.
  const channelsKey = JSON.stringify(channels);

  useEffect(() => {
    onResult(null);
    request({
      audience,
      body,
      category,
      channels: JSON.parse(channelsKey) as string[],
      filters,
      scheduledAt,
      smsBody,
    });

    return () => controller.current?.abort();
  }, [
    audience,
    body,
    category,
    channelsKey,
    filters,
    onResult,
    request,
    scheduledAt,
    smsBody,
  ]);

  return (
    <div className="col-span-full grid gap-3">
      <div className="bg-muted/40 flex items-center gap-3 rounded-lg border p-4">
        <Users className="text-muted-foreground h-5 w-5 shrink-0" />

        <div className="min-w-0 text-sm">
          {renderSummary(t, loading, result, options.channels)}
        </div>
      </div>

      {result?.sms ? <SmsEstimate estimate={result.sms} /> : null}
    </div>
  );
}
