import { router, usePage } from "@inertiajs/react";
import { LogOut, VenetianMask } from "lucide-react";
import { Button } from "@/components/shadcn/ui/button";
import { leave as leaveImpersonation } from "@/generated/routes/impersonate";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";

const USER_PLACEHOLDER = "\u0000";

/**
 * Sticky banner shown while the session is impersonating another user. Renders
 * nothing otherwise. The exit button returns to the original account via the
 * shared `impersonate.leave` route (open to every authenticated user).
 */
export function ImpersonationBanner() {
  const { impersonate } = usePage<SharedData>().props;
  const t = useT();

  if (!impersonate?.active) {
    return null;
  }

  const signedInAs = impersonate.impersonator
    ? ` — ${t("ui.impersonation.signed_in_as", { name: impersonate.impersonator })}`
    : "";

  const stop = () => {
    router.post(leaveImpersonation.url());
  };

  return (
    <div className="flex items-center gap-3 bg-amber-500 px-4 py-1.5 text-sm text-amber-950">
      <VenetianMask aria-hidden className="hidden size-4 shrink-0 sm:block" />
      <p
        className="min-w-0 flex-1 truncate"
        title={`${t("ui.impersonation.active", { user: impersonate.user })}${signedInAs}`}
      >
        <span className="sm:hidden">
          <WithUser
            text={t("ui.impersonation.viewing_as", { user: USER_PLACEHOLDER })}
            user={impersonate.user}
          />
        </span>
        <span className="hidden sm:inline">
          <WithUser
            text={t("ui.impersonation.active", { user: USER_PLACEHOLDER })}
            user={impersonate.user}
          />
          {signedInAs}
        </span>
      </p>
      <Button
        className="h-7 shrink-0 rounded-full border-amber-950/70 bg-transparent px-3 font-semibold text-amber-950 hover:bg-amber-950/10 hover:text-amber-950 focus-visible:ring-amber-950/40"
        onClick={stop}
        size="sm"
        variant="outline"
      >
        <LogOut aria-hidden className="size-3.5" />
        {t("ui.impersonation.exit")}
      </Button>
    </div>
  );
}

function WithUser({ text, user }: { text: string; user: string }) {
  const [before, after] = text.split(USER_PLACEHOLDER);

  return (
    <>
      {before}
      <strong className="font-semibold">{user}</strong>
      {after}
    </>
  );
}
