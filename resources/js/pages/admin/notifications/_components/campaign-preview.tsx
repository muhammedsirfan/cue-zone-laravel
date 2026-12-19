import { Bell, Mail, Paperclip, Smartphone } from "lucide-react";
import type { ReactNode } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { ScrollArea } from "@/components/shadcn/ui/scroll-area";
import { Separator } from "@/components/shadcn/ui/separator";

/**
 * Which campaign field a channel's content key falls back to. Mirrors
 * `CampaignChannelEnum::sharedFallbacks()`; the server stays the authority, and
 * this only decides what the operator is shown before sending.
 */
const SHARED_FALLBACKS: Record<string, "title" | "body"> = {
  body: "body",
  subject: "title",
  title: "title",
};

export type PreviewValues = {
  body: string;
  /** Keyed by channel; a channel the operator never opened has no entry. */
  content: Record<string, Record<string, unknown> | undefined>;
  title: string;
};

/** A channel's own value, or the shared message it inherits. */
export function resolveField(
  values: PreviewValues,
  channel: string,
  key: string
): string {
  const override = values.content[channel]?.[key];

  if (typeof override === "string" && override.trim() !== "") {
    return override;
  }

  const fallback = SHARED_FALLBACKS[key];

  return fallback ? values[fallback] : "";
}

function Frame({
  children,
  icon,
  title,
}: {
  children: ReactNode;
  icon: ReactNode;
  title: string;
}) {
  return (
    <section className="space-y-2">
      <div className="text-muted-foreground flex items-center gap-2 text-sm">
        {icon}
        <span>{title}</span>
      </div>
      {children}
    </section>
  );
}

function Empty({ children }: { children: ReactNode }) {
  return <span className="text-muted-foreground italic">{children}</span>;
}

/** A system notification, roughly as the OS will draw it. */
function PushPreview({ values }: { values: PreviewValues }) {
  const push = values.content.fcm ?? {};
  const silent = push.sound === false;

  return (
    <Frame icon={<Smartphone className="h-4 w-4" />} title="Push notification">
      <div className="bg-card flex gap-3 rounded-lg border p-3 shadow-sm">
        <div className="bg-muted mt-0.5 h-8 w-8 shrink-0 rounded-md" />
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-medium">
            {resolveField(values, "fcm", "title") || <Empty>No title</Empty>}
          </p>
          <p className="text-muted-foreground line-clamp-2 text-sm">
            {resolveField(values, "fcm", "body") || <Empty>No message</Empty>}
          </p>
        </div>
        {silent ? <Badge variant="outline">Silent</Badge> : null}
      </div>
    </Frame>
  );
}

/** The inbox line plus the body, rendered as the recipient will see it. */
function MailPreview({ values }: { values: PreviewValues }) {
  const mail = values.content.mail ?? {};
  const html = typeof mail.html === "string" ? mail.html : "";
  const attachments = Array.isArray(mail.attachments) ? mail.attachments : [];

  return (
    <Frame icon={<Mail className="h-4 w-4" />} title="Email">
      <div className="bg-card rounded-lg border">
        <div className="border-b p-3">
          <p className="text-sm font-medium">
            {resolveField(values, "mail", "subject") || (
              <Empty>No subject</Empty>
            )}
          </p>
        </div>

        <div className="space-y-2 p-3">
          <p className="text-sm font-medium">
            {resolveField(values, "mail", "title")}
          </p>

          {html ? (
            // Sanitized on WRITE by FileHelper::sanitizeHtml() before it is
            // stored, so a saved campaign's body carries no script or event
            // handlers. Unsaved text typed here is the author's own.
            <div
              className="prose prose-sm dark:prose-invert max-w-none"
              // biome-ignore lint/security/noDangerouslySetInnerHtml: see above
              dangerouslySetInnerHTML={{ __html: html }}
            />
          ) : (
            <p className="text-muted-foreground text-sm">
              {values.body || <Empty>No message</Empty>}
            </p>
          )}

          {attachments.length > 0 ? (
            <p className="text-muted-foreground flex items-center gap-1.5 text-xs">
              <Paperclip className="h-3.5 w-3.5" />
              {attachments.length} attachment
              {attachments.length === 1 ? "" : "s"}
            </p>
          ) : null}
        </div>
      </div>
    </Frame>
  );
}

/** A row in the notification bell. */
function InAppPreview({ values }: { values: PreviewValues }) {
  return (
    <Frame icon={<Bell className="h-4 w-4" />} title="In-app">
      <div className="bg-muted/40 rounded-lg border p-3">
        <p className="text-sm font-medium">
          {resolveField(values, "database", "title") || <Empty>No title</Empty>}
        </p>
        <p className="text-muted-foreground line-clamp-2 text-sm">
          {resolveField(values, "database", "body") || (
            <Empty>No message</Empty>
          )}
        </p>
      </div>
    </Frame>
  );
}

/**
 * What each selected channel will actually send, with overrides resolved.
 *
 * Shown before sending because a campaign cannot be recalled: once push has
 * gone to a device or an email has left the transport, the only remedy is a
 * second message apologising for the first.
 */
export function CampaignPreview({
  channels,
  values,
}: {
  channels: string[];
  values: PreviewValues;
}) {
  if (channels.length === 0) {
    return (
      <p className="text-muted-foreground text-sm">
        Choose at least one channel to preview.
      </p>
    );
  }

  return (
    <ScrollArea className="max-h-[60vh]">
      <div className="space-y-4 pe-3">
        {channels.includes("fcm") ? <PushPreview values={values} /> : null}
        {channels.includes("fcm") && channels.length > 1 ? <Separator /> : null}

        {channels.includes("mail") ? <MailPreview values={values} /> : null}
        {channels.includes("mail") && channels.includes("database") ? (
          <Separator />
        ) : null}

        {channels.includes("database") ? (
          <InAppPreview values={values} />
        ) : null}
      </div>
    </ScrollArea>
  );
}
