import { Head, router, usePage } from "@inertiajs/react";
import {
  BellOff,
  BellRing,
  Monitor,
  Smartphone,
  Trash2,
  Volume2,
} from "lucide-react";
import { Alert, AlertDescription } from "@/components/shadcn/ui/alert";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Skeleton } from "@/components/shadcn/ui/skeleton";
import { Switch } from "@/components/shadcn/ui/switch";
import HeadingSmall from "@/components/shell/heading-small";
import { XDeferred } from "@/components/x/x-deferred";
import {
  destroy as destroyDevice,
  update as updateDevice,
} from "@/generated/routes/notifications/devices";
import { update as updatePreferences } from "@/generated/routes/notifications/preferences";
import { useNotificationSound } from "@/hooks/use-notification-sound";
import { useWebPush, type WebPushStatus } from "@/hooks/use-web-push";
import { formatDate } from "@/lib/datetime";
import { useT } from "@/lib/i18n";

type Option = { label: string; value: string };

type CategoryOption = Option & { channels: string[]; optOutable: boolean };

type Device = {
  uuid: string;
  device_id: string;
  device_name: string | null;
  platform: string;
  platform_label: string;
  browser: string | null;
  app_version: string | null;
  push_enabled: boolean;
  last_used_at: string | null;
  failed_at: string | null;
};

/**
 * A user's opt-outs, per (channel, category). Only opt-outs are stored, so a
 * missing key means subscribed.
 */
function PreferenceMatrix({
  categories,
  channels,
  preferences,
}: {
  categories: CategoryOption[];
  channels: Option[];
  preferences: Record<string, boolean>;
}) {
  const toggle = (channel: string, category: string, subscribed: boolean) =>
    router.patch(
      updatePreferences().url,
      { category, channel, opted_out: !subscribed },
      { preserveScroll: true }
    );

  return (
    <div className="overflow-x-auto rounded-lg border">
      <table className="w-full text-sm">
        <thead>
          <tr className="border-b">
            <th className="p-3 text-start font-medium">Type</th>
            {channels.map((channel) => (
              <th className="p-3 text-center font-medium" key={channel.value}>
                {channel.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {categories.map((category) => (
            <tr className="border-b last:border-0" key={category.value}>
              <td className="p-3">
                <span className="font-medium">{category.label}</span>
                {!category.optOutable && (
                  <span className="text-muted-foreground ms-2 text-xs">
                    Always on
                  </span>
                )}
              </td>

              {channels.map((channel) => {
                const key = `${channel.value}.${category.value}`;
                // Security is rendered locked on; the server enforces the same
                // rule, so a hand-crafted request cannot mute it either.
                const subscribed =
                  !category.optOutable || preferences[key] !== true;

                if (!category.channels.includes(channel.value)) {
                  return <td className="p-3" key={channel.value} />;
                }

                return (
                  <td className="p-3 text-center" key={channel.value}>
                    <Switch
                      aria-label={`${category.label} over ${channel.label}`}
                      checked={subscribed}
                      disabled={!category.optOutable}
                      onCheckedChange={() =>
                        toggle(channel.value, category.value, subscribed)
                      }
                    />
                  </td>
                );
              })}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/**
 * Every state other than "ready to enable" gets its own explanation, rather than
 * a silently dead toggle.
 */
const STATUS_COPY: Record<WebPushStatus, string | null> = {
  checking: null,
  default: null,
  denied:
    "Notifications are blocked for this site. To turn them back on, allow notifications in your browser's site settings and reload.",
  enabled: null,
  error: "Something went wrong while enabling notifications.",
  registering: null,
  "requires-install":
    "On iPhone and iPad, notifications only work once this app is added to your Home Screen. Tap Share, then Add to Home Screen, and open it from there.",
  unconfigured:
    "Push notifications are not configured for this application yet. An administrator needs to add the Firebase credentials.",
  unsupported: "This browser does not support push notifications.",
};

function DeviceIcon({ platform }: { platform: string }) {
  return platform === "web" ? (
    <Monitor className="text-muted-foreground h-4 w-4" />
  ) : (
    <Smartphone className="text-muted-foreground h-4 w-4" />
  );
}

function DeviceList() {
  const { devices } = usePage<{ devices?: Device[] }>().props;

  if (!devices || devices.length === 0) {
    return (
      <p className="text-muted-foreground text-sm">
        No devices registered yet. Turn notifications on above to register this
        one.
      </p>
    );
  }

  return (
    <ul className="divide-y rounded-lg border">
      {devices.map((device) => (
        <li className="flex items-center gap-3 p-3" key={device.uuid}>
          <DeviceIcon platform={device.platform} />

          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-medium">
              {device.device_name ?? "Unknown device"}
            </p>
            <p className="text-muted-foreground truncate text-xs">
              {device.platform_label}
              {device.app_version ? ` · ${device.app_version}` : ""}
              {device.last_used_at
                ? ` · last used ${formatDate(device.last_used_at)}`
                : ""}
            </p>
          </div>

          {device.failed_at && <Badge variant="destructive">Unreachable</Badge>}

          <Switch
            aria-label={`Notifications for ${device.device_name ?? "this device"}`}
            checked={device.push_enabled}
            onCheckedChange={(checked) =>
              router.patch(
                updateDevice(device.uuid).url,
                { push_enabled: checked },
                { preserveScroll: true }
              )
            }
          />

          <Button
            aria-label="Remove device"
            onClick={() =>
              router.delete(destroyDevice(device.uuid).url, {
                preserveScroll: true,
              })
            }
            size="icon"
            type="button"
            variant="ghost"
          >
            <Trash2 className="h-4 w-4" />
          </Button>
        </li>
      ))}
    </ul>
  );
}

function SoundToggle() {
  const t = useT();
  const { muted, setMuted } = useNotificationSound();

  return (
    <div className="flex items-center justify-between rounded-lg border p-4">
      <div className="flex items-start gap-3">
        <Volume2 className="text-muted-foreground mt-0.5 h-5 w-5" />
        <div className="space-y-0.5">
          <p className="text-sm font-medium">
            {t("ui.notifications_toast.sound")}
          </p>
          <p className="text-muted-foreground text-sm">
            {t("ui.notifications_toast.sound_help")}
          </p>
        </div>
      </div>

      <Switch
        aria-label={t("ui.notifications_toast.sound")}
        checked={!muted}
        onCheckedChange={(checked) => setMuted(!checked)}
      />
    </div>
  );
}

export default function NotificationSettings() {
  const { categories, channels, preferences } = usePage<{
    categories: CategoryOption[];
    channels: Option[];
    preferences: Record<string, boolean>;
  }>().props;
  const { disable, enable, error, status } = useWebPush();

  const message = error ?? STATUS_COPY[status];
  const busy = status === "registering" || status === "checking";
  const canToggle = status === "default" || status === "enabled";

  return (
    <>
      <Head title="Notification settings" />

      <div className="space-y-6">
        <HeadingSmall
          description="Choose how this app reaches you when it isn't open"
          title="Notifications"
        />

        <div className="flex items-center justify-between rounded-lg border p-4">
          <div className="flex items-start gap-3">
            {status === "enabled" ? (
              <BellRing className="text-muted-foreground mt-0.5 h-5 w-5" />
            ) : (
              <BellOff className="text-muted-foreground mt-0.5 h-5 w-5" />
            )}
            <div className="space-y-0.5">
              <p className="text-sm font-medium">Push notifications</p>
              <p className="text-muted-foreground text-sm">
                {status === "enabled"
                  ? "This device is registered and will receive notifications."
                  : "Get notified on this device, even when the app is closed."}
              </p>
            </div>
          </div>

          <Switch
            aria-label="Push notifications on this device"
            checked={status === "enabled"}
            disabled={!canToggle || busy}
            onCheckedChange={(checked) => (checked ? enable() : disable())}
          />
        </div>

        <SoundToggle />

        {message && (
          <Alert>
            <AlertDescription>{message}</AlertDescription>
          </Alert>
        )}

        <div className="space-y-3">
          <HeadingSmall
            description="Choose what reaches you, and how. Turning a type off here applies everywhere, not just this device."
            title="What you receive"
          />

          <PreferenceMatrix
            categories={categories}
            channels={channels}
            preferences={preferences}
          />
        </div>

        <div className="space-y-3">
          <HeadingSmall
            description="Everywhere you're signed in and able to receive notifications"
            title="Your devices"
          />

          <XDeferred
            data="devices"
            fallback={<Skeleton className="h-24 w-full" />}
          >
            <DeviceList />
          </XDeferred>
        </div>
      </div>
    </>
  );
}
