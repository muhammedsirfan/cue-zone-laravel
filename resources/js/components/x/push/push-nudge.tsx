import { Link, usePage } from "@inertiajs/react";
import { Bell } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import type { Nudge } from "@/components/x/nudges/nudge";
import { edit as notificationSettings } from "@/generated/routes/notifications";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { useWebPush } from "@/hooks/use-web-push";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";

const DISMISSED_KEY = "push:prompt-dismissed";

function wasDismissed(): boolean {
  try {
    return window.localStorage.getItem(DISMISSED_KEY) === "1";
  } catch {
    return false;
  }
}

function rememberDismissal(): void {
  try {
    window.localStorage.setItem(DISMISSED_KEY, "1");
  } catch {
    // Non-fatal: the nudge simply reappears next session.
  }
}

/**
 * A one-time, dismissible nudge to enable push. Browsers penalise unprompted
 * requests, so `Notification.requestPermission()` happens inside a real click.
 */
export function usePushNudge(): Nudge | null {
  const mounted = useHasMounted();
  const { auth } = usePage<SharedData>().props;
  const { enable, status } = useWebPush();
  const [dismissed, setDismissed] = useState(wasDismissed);
  const t = useT();

  // Only shown before a choice is made: a denial cannot be undone from the page.
  if (!(mounted && auth.user) || dismissed || status !== "default") {
    return null;
  }

  const dismiss = () => {
    rememberDismissal();
    setDismissed(true);
  };

  return {
    actions: (
      <>
        <Button
          nativeButton={false}
          render={<Link href={notificationSettings()} />}
          size="sm"
          variant="ghost"
        >
          {t("ui.nudges.push.manage")}
        </Button>
        <Button
          onClick={async () => {
            await enable();
            dismiss();
          }}
          size="sm"
          type="button"
        >
          {t("ui.nudges.push.enable")}
        </Button>
      </>
    ),
    description: t("ui.nudges.push.description"),
    dismiss,
    icon: Bell,
    id: "push-opt-in",
    title: t("ui.nudges.push.title"),
  };
}
