import { usePage } from "@inertiajs/react";
import { ChevronsUpDown } from "lucide-react";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from "@/components/shadcn/ui/dropdown-menu";
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/shadcn/ui/sidebar";
import { UserInfo } from "@/components/shell/user-info";
import { UserMenuContent } from "@/components/shell/user-menu-content";
import { useIsMobile } from "@/hooks/use-mobile";
import type { SharedData } from "@/types";

export function NavUser() {
  const { auth } = usePage<SharedData>().props;
  const { state } = useSidebar();
  const isMobile = useIsMobile(768);

  let dropdownSide: "bottom" | "inline-end" | "inline-start" = "inline-end";
  if (isMobile) {
    dropdownSide = "bottom";
  } else if (state === "collapsed") {
    dropdownSide = "inline-start";
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger
            render={
              <SidebarMenuButton
                className="group text-sidebar-accent-foreground data-[state=open]:bg-sidebar-accent"
                size="lg"
              />
            }
          >
            <UserInfo user={auth.user} />
            <ChevronsUpDown className="ms-auto size-4" />
          </DropdownMenuTrigger>
          <DropdownMenuContent
            align="end"
            className="w-(--anchor-width) min-w-56 rounded-lg"
            side={dropdownSide}
          >
            <UserMenuContent user={auth.user} />
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  );
}
