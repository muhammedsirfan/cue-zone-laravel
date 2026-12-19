import { router, usePage } from "@inertiajs/react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import { XStatCard } from "@/components/x/dashboard/x-stat-card";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { XDeferred } from "@/components/x/x-deferred";
import {
  cancel as cancelCampaign,
  index as notifications,
} from "@/generated/routes/admin/notifications";
import { formatDateTime } from "@/lib/datetime";
import { TOPIC_AUDIENCES } from "./_components/form-page";

type Delivery = {
  channel: string;
  state: string;
  reachable_count: number;
  sent_count: number;
  failed_count: number;
  failure_reason: string | null;
};

/**
 * A short summary of what a channel changed, since the per-channel content is
 * now the only place an image or link lives.
 */
function describeOverrides(
  channel: string,
  content: Record<string, unknown> | undefined
): string {
  if (!content) {
    return "Shared message";
  }

  const parts = Object.entries(content)
    .filter(([, value]) =>
      Array.isArray(value) ? value.length > 0 : value !== null && value !== ""
    )
    .map(([key]) => key);

  if (channel === "fcm" && content.sound === false) {
    parts.push("silent");
  }

  return parts.length > 0 ? parts.join(", ") : "Shared message";
}

const CHANNEL_LABELS: Record<string, string> = {
  database: "In-app",
  fcm: "Push",
  mail: "Email",
};

type Campaign = {
  uuid: string;
  title: string;
  body: string;
  audience: string;
  category: string;
  channels: string[];
  content: Record<string, Record<string, unknown>> | null;
  deliveries: Delivery[];
  filters: Record<string, unknown> | null;
  topic: string | null;
  state: string;
  scheduled_at: string | null;
  sent_at: string | null;
  failure_reason: string | null;
  recipients_count: number;
  sent_count: number;
  failed_count: number;
  created_at: string;
  created_by_name: string | null;
};

type Audit = {
  id: number;
  event: string;
  user: string | null;
  created_at: string | null;
  modified: string[];
};

const STATE_VARIANTS: Record<
  string,
  "default" | "secondary" | "destructive" | "outline"
> = {
  cancelled: "outline",
  draft: "outline",
  failed: "destructive",
  queued: "secondary",
  scheduled: "secondary",
  sending: "secondary",
  sent: "default",
};

function Detail({ label, value }: { label: string; value: React.ReactNode }) {
  return (
    <div className="flex items-start justify-between gap-4 py-2.5">
      <dt className="text-muted-foreground text-sm">{label}</dt>
      <dd className="text-end text-sm">{value}</dd>
    </div>
  );
}

export default function ShowNotification({ campaign }: { campaign: Campaign }) {
  const breadcrumbs: XBreadcrumbItem[] = [
    { href: notifications(), label: "Notifications" },
    { label: campaign.title },
  ];

  const isTopic = TOPIC_AUDIENCES.includes(campaign.audience);

  const cancellable =
    campaign.state === "draft" || campaign.state === "scheduled";

  return (
    <XPage
      actions={
        cancellable ? (
          <Button
            onClick={() =>
              router.post(
                cancelCampaign(campaign.uuid).url,
                {},
                { preserveScroll: true }
              )
            }
            type="button"
            variant="outline"
          >
            Cancel campaign
          </Button>
        ) : null
      }
      breadcrumbs={breadcrumbs}
      heading={campaign.title}
    >
      <div className="grid gap-4 md:grid-cols-4">
        <XStatCard
          index={0}
          label="Users matched"
          value={isTopic ? "—" : campaign.recipients_count}
        />
        <XStatCard
          index={1}
          label="Channels"
          value={campaign.channels.length}
        />
        <XStatCard index={2} label="Delivered" value={campaign.sent_count} />
        <XStatCard index={3} label="Failed" value={campaign.failed_count} />
      </div>

      <Card className="mt-4">
        <CardHeader>
          <CardTitle>Delivery by channel</CardTitle>
          <CardDescription>
            Each channel is sent and recorded independently, so one failing does
            not resend the others.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {campaign.deliveries.length === 0 ? (
            <p className="text-muted-foreground text-sm">
              This campaign has not started sending yet.
            </p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="text-muted-foreground border-b text-start">
                    <th className="pb-2 font-medium">Channel</th>
                    <th className="pb-2 font-medium">State</th>
                    <th className="pb-2 text-end font-medium">Reachable</th>
                    <th className="pb-2 text-end font-medium">Sent</th>
                    <th className="pb-2 text-end font-medium">Failed</th>
                    <th className="pb-2 text-end font-medium">Options</th>
                  </tr>
                </thead>
                <tbody>
                  {campaign.deliveries.map((delivery) => (
                    <tr
                      className="border-b last:border-0"
                      key={delivery.channel}
                    >
                      <td className="py-2">
                        {CHANNEL_LABELS[delivery.channel] ?? delivery.channel}
                      </td>
                      <td className="py-2">
                        <Badge
                          variant={STATE_VARIANTS[delivery.state] ?? "outline"}
                        >
                          {delivery.state}
                        </Badge>
                        {delivery.failure_reason ? (
                          <span className="text-muted-foreground ms-2 text-xs">
                            {delivery.failure_reason}
                          </span>
                        ) : null}
                      </td>
                      <td className="py-2 text-end tabular-nums">
                        {delivery.reachable_count}
                      </td>
                      <td className="py-2 text-end tabular-nums">
                        {delivery.sent_count}
                      </td>
                      <td className="py-2 text-end tabular-nums">
                        {delivery.failed_count}
                      </td>
                      <td className="py-2 text-end">
                        <span className="text-muted-foreground text-xs">
                          {describeOverrides(
                            delivery.channel,
                            campaign.content?.[delivery.channel]
                          )}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>

      <div className="mt-4 grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Message</CardTitle>
            <CardDescription>What recipients saw.</CardDescription>
          </CardHeader>
          <CardContent>
            <p className="text-sm font-medium">{campaign.title}</p>
            <p className="text-muted-foreground mt-1 text-sm">
              {campaign.body}
            </p>

            <dl className="mt-4 divide-y">
              <Detail
                label="State"
                value={
                  <Badge variant={STATE_VARIANTS[campaign.state] ?? "outline"}>
                    {campaign.state}
                  </Badge>
                }
              />
              <Detail label="Audience" value={campaign.audience} />
              {campaign.topic && (
                <Detail label="Topic" value={campaign.topic} />
              )}
              <Detail
                label="Scheduled"
                value={formatDateTime(campaign.scheduled_at)}
              />
              <Detail label="Sent" value={formatDateTime(campaign.sent_at)} />
              <Detail
                label="Created by"
                value={campaign.created_by_name ?? "—"}
              />
            </dl>

            {campaign.failure_reason && (
              <p className="border-destructive/30 bg-destructive/5 text-destructive mt-4 rounded-md border p-3 text-sm">
                {campaign.failure_reason}
              </p>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Targeting</CardTitle>
            <CardDescription>
              The filters this campaign was sent with, exactly as stored.
            </CardDescription>
          </CardHeader>
          <CardContent>
            {campaign.filters && Object.keys(campaign.filters).length > 0 ? (
              <dl className="divide-y">
                {Object.entries(campaign.filters).map(([key, value]) => (
                  <Detail
                    key={key}
                    label={key.replaceAll("_", " ")}
                    value={
                      Array.isArray(value) ? value.join(", ") : String(value)
                    }
                  />
                ))}
              </dl>
            ) : (
              <p className="text-muted-foreground text-sm">
                No filters — this campaign targeted everyone eligible.
              </p>
            )}
          </CardContent>
        </Card>
      </div>

      <Card className="mt-4">
        <CardHeader>
          <CardTitle>History</CardTitle>
          <CardDescription>Recent changes to this campaign.</CardDescription>
        </CardHeader>
        <CardContent>
          <XDeferred
            data="audits"
            fallback={<Skeleton className="h-24 w-full" />}
          >
            <AuditList />
          </XDeferred>
        </CardContent>
      </Card>
    </XPage>
  );
}

function AuditList() {
  const { audits } = usePage<{ audits?: Audit[] }>().props;

  if (!audits || audits.length === 0) {
    return (
      <p className="text-muted-foreground text-sm">Nothing recorded yet.</p>
    );
  }

  return (
    <ol className="space-y-3">
      {audits.map((audit) => (
        <li
          className="flex items-baseline justify-between gap-4"
          key={audit.id}
        >
          <span className="text-sm">
            <span className="font-medium capitalize">{audit.event}</span>
            {audit.user && (
              <span className="text-muted-foreground"> by {audit.user}</span>
            )}
          </span>
          <span className="text-muted-foreground text-xs">
            {formatDateTime(audit.created_at)}
          </span>
        </li>
      ))}
    </ol>
  );
}
