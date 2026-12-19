import { usePage } from "@inertiajs/react";
import { Download, Share } from "lucide-react";
import { useState } from "react";
import { Button } from "@/components/shadcn/ui/button";
import type { Nudge } from "@/components/x/nudges/nudge";
import { useHasMounted } from "@/hooks/use-has-mounted";
import { useInstallPrompt } from "@/hooks/use-install-prompt";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";

const DISMISSED_KEY = "pwa:install-dismissed";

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
 * A dismissible nudge to install the PWA, offered only while the browser has an
 * install prompt to offer. Chromium fires that event once per page load, so it
 * is captured before hydration by `@/lib/install-prompt`.
 */
export function useInstallNudge(): Nudge | null {
  const mounted = useHasMounted();
  const { auth } = usePage<SharedData>().props;
  const { canInstall, installed, isIos, promptInstall } = useInstallPrompt();
  const [dismissed, setDismissed] = useState(wasDismissed);
  const t = useT();

  // iOS has no programmatic install, so `canInstall` is never true there. Left
  // to that check alone, iPhone users would see nothing at all — and on iOS an
  // installed app is also the only way to receive push.
  const showIosSteps = isIos && !installed;

  if (!(mounted && auth.user) || dismissed || !(canInstall || showIosSteps)) {
    return null;
  }

  const dismiss = () => {
    rememberDismissal();
    setDismissed(true);
  };

  return {
    actions: showIosSteps ? null : (
      <Button
        onClick={async () => {
          await promptInstall();
          // Accepted or not, the one-shot event is spent — stop asking.
          dismiss();
        }}
        size="sm"
        type="button"
      >
        {t("ui.nudges.install.action")}
      </Button>
    ),
    description: showIosSteps
      ? t("ui.nudges.install.ios_description")
      : t("ui.nudges.install.description"),
    dismiss,
    icon: showIosSteps ? Share : Download,
    id: "pwa-install",
    title: t("ui.nudges.install.title"),
  };
}
