import { Link, router } from "@inertiajs/react";
import { LogOut, Settings } from "lucide-react";
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
} from "@/components/shadcn/ui/dropdown-menu";
import { UserInfo } from "@/components/shell/user-info";
import { logout } from "@/generated/routes";
import { edit } from "@/generated/routes/profile";
import { useMobileNavigation } from "@/hooks/use-mobile-navigation";
import { useT } from "@/lib/i18n";
import { resetTrail } from "@/lib/navigation-trail";
import { clearRecents } from "@/lib/recent-items";
import type { User } from "@/types";

type UserMenuContentProps = {
  user: User;
};

export function UserMenuContent({ user }: UserMenuContentProps) {
  const cleanup = useMobileNavigation();
  const t = useT();

  const handleLogout = () => {
    cleanup();
    clearRecents();
    router.flushAll();
  };

  return (
    <>
      <DropdownMenuGroup>
        <DropdownMenuLabel className="p-0 font-normal">
          <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <UserInfo showEmail={true} showRole={true} user={user} />
          </div>
        </DropdownMenuLabel>
      </DropdownMenuGroup>
      <DropdownMenuSeparator />
      <DropdownMenuGroup>
        <DropdownMenuItem
          render={
            <Link
              as="div"
              className="block w-full cursor-pointer"
              href={edit()}
              onClick={() => {
                resetTrail();
                cleanup();
              }}
              prefetch
            />
          }
        >
          <Settings className="me-2" />
          {t("ui.shell.settings")}
        </DropdownMenuItem>
      </DropdownMenuGroup>
      <DropdownMenuSeparator />
      <DropdownMenuItem
        render={
          <Link
            as="div"
            className="block w-full cursor-pointer"
            data-test="logout-button"
            href={logout()}
            onClick={() => {
              resetTrail();
              handleLogout();
            }}
          />
        }
      >
        <LogOut className="me-2" />
        {t("ui.shell.log_out")}
      </DropdownMenuItem>
    </>
  );
}
