import { MessageSquareText } from "lucide-react";
import { formatDate } from "@/lib/datetime";
import { useT } from "@/lib/i18n";

export type SmsEstimateData = {
  daily_remaining: number | null;
  encoding: string;
  recipients: number;
  refusal: string | null;
  segments: number;
  send_day: string;
  total_segments: number;
};

/**
 * What the text message will use, before anything is sent: recipients, billed
 * segments and the cap of the day it goes out. A refusal is a hard stop the
 * server enforces too, so it reads as an error rather than a hint.
 */
export function SmsEstimate({ estimate }: { estimate: SmsEstimateData }) {
  const t = useT();
  const day = formatDate(estimate.send_day);

  return (
    <div
      className="bg-muted/40 flex items-start gap-3 rounded-lg border p-4 text-sm"
      data-testid="sms-estimate"
    >
      <MessageSquareText className="text-muted-foreground mt-0.5 h-5 w-5 shrink-0" />

      <div className="grid gap-1">
        <p className="font-medium">{t("ui.campaigns.sms_estimate.title")}</p>
        <p className="text-muted-foreground">
          {[
            t("ui.campaigns.sms_estimate.recipients", {
              count: estimate.recipients,
            }),
            t("ui.campaigns.sms_estimate.segments", {
              count: estimate.segments,
              encoding: estimate.encoding.toUpperCase(),
            }),
            t("ui.campaigns.sms_estimate.total", {
              count: estimate.total_segments,
            }),
            estimate.daily_remaining === null
              ? null
              : t("ui.campaigns.sms_estimate.remaining", {
                  count: estimate.daily_remaining,
                  day,
                }),
          ]
            .filter(Boolean)
            .join(" · ")}
        </p>
        {estimate.refusal !== null && (
          <p className="text-destructive" role="alert">
            {t("ui.campaigns.sms_estimate.daily_cap", { day })}
          </p>
        )}
      </div>
    </div>
  );
}
