import { Link, usePage } from "@inertiajs/react";
import { cn } from "cn";
import { Moon, Settings, Sun } from "lucide-react";
import { useEffect, useState } from "react";
import {
  Avatar,
  AvatarFallback,
  AvatarImage,
} from "@/components/shadcn/ui/avatar";
import { Button, buttonVariants } from "@/components/shadcn/ui/button";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import {
  Tooltip,
  TooltipContent,
  TooltipProvider,
  TooltipTrigger,
} from "@/components/shadcn/ui/tooltip";
import { NotificationBell } from "@/components/x/notifications/notification-bell";
import { ConnectionStatus } from "@/components/x/realtime/connection-status";
import { edit as profileEdit } from "@/generated/routes/profile";
import { useAppearance } from "@/hooks/use-appearance";
import { useInitials } from "@/hooks/use-initials";
import { useT } from "@/lib/i18n";
import type { SharedData } from "@/types";
import { UserMenuContent } from "./user-menu-content";

export function AppHeaderRight() {
  const { resolvedAppearance, updateAppearance } = useAppearance();

  const { auth } = usePage<SharedData>().props;

  const getInitials = useInitials();
  const t = useT();

  const { user } = auth;

  // `resolvedAppearance` depends on `window.matchMedia` for the "system"
  // preference, which is unavailable during SSR. Gate the icon behind a
  // post-hydration flag so the first client render matches the server (Moon)
  // and only then reflects the real theme, avoiding a hydration mismatch.
  const [mounted, setMounted] = useState(false);
  useEffect(() => setMounted(true), []);

  const isDark = mounted && resolvedAppearance === "dark";

  const toggleTheme = () => {
    updateAppearance(resolvedAppearance === "dark" ? "light" : "dark");
  };

  return (
    <TooltipProvider>
      <div className="ms-auto flex items-center gap-2">
        <ConnectionStatus className="hidden sm:inline-flex" />

        <NotificationBell />

        <Tooltip>
          <TooltipTrigger
            render={
              <Button
                aria-label={
                  isDark
                    ? t("ui.shell.switch_to_light")
                    : t("ui.shell.switch_to_dark")
                }
                className="max-sm:size-10"
                onClick={toggleTheme}
                size="icon"
                variant="ghost"
              />
            }
          >
            {isDark ? (
              <Sun className="h-5 w-5" />
            ) : (
              <Moon className="h-5 w-5" />
            )}
          </TooltipTrigger>
          <TooltipContent>
            <p>{t("ui.shell.toggle_theme")}</p>
          </TooltipContent>
        </Tooltip>

        <Tooltip>
          <TooltipTrigger
            render={
              <Link
                aria-label={t("ui.shell.settings")}
                className={cn(
                  buttonVariants({ size: "icon", variant: "ghost" }),
                  "max-sm:size-10"
                )}
                href={profileEdit()}
              />
            }
          >
            <Settings className="animate-tada h-5 w-5" />
          </TooltipTrigger>
          <TooltipContent>
            <p>{t("ui.shell.settings")}</p>
          </TooltipContent>
        </Tooltip>

        <div className="bg-border mx-2 h-4 w-px" />

        <DropdownMenu>
          <DropdownMenuTrigger
            nativeButton={false}
            render={
              <Avatar className="h-8 w-8 cursor-pointer overflow-hidden rounded-full max-sm:size-10" />
            }
          >
            <AvatarImage alt={user.name} src={user.avatar} />
            <AvatarFallback className="rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
              {getInitials(user.name)}
            </AvatarFallback>
          </DropdownMenuTrigger>
          <DropdownMenuContent
            align="end"
            className="w-(--anchor-width) min-w-56 rounded-lg"
            side="bottom"
          >
            <UserMenuContent user={auth.user} />
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </TooltipProvider>
  );
}
