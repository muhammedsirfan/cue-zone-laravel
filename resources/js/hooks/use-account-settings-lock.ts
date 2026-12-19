import { usePage } from "@inertiajs/react";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";

/**
 * Why the profile and password forms are read-only, or null when they can be
 * saved. The server refuses both saves while impersonating (`impersonate.protect`).
 */
export function useAccountSettingsLock(): string | null {
  const { impersonate } = usePage<SharedData>().props;
  const t = useT();

  return impersonate?.active
    ? t("ui.impersonation.settings_locked", { user: impersonate.user })
    : null;
}
