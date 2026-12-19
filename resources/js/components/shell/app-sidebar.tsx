import { Link, router } from "@inertiajs/react";
import { useEffect } from "react";
import { useDirection } from "@/components/shadcn/ui/direction";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/shadcn/ui/sidebar";
import { NavBadgesLive } from "@/components/shell/nav-badge";
import { NavMain } from "@/components/shell/nav-main";
import { NavUser } from "@/components/shell/nav-user";
import { SidebarNudges } from "@/components/shell/sidebar-nudges";
import { home } from "@/generated/routes";
import { useNavItems } from "@/hooks/use-nav-items";
import AppLogo from "./app-logo";

export function AppSidebar() {
  const direction = useDirection();
  const filteredMenu = useNavItems();
  const { isMobile, setOpenMobile } = useSidebar();

  // The shell persists across visits, so on a phone the drawer over the old
  // page has to be dismissed once the new one has loaded.
  useEffect(
    () =>
      router.on("navigate", () => {
        if (isMobile) {
          setOpenMobile(false);
        }
      }),
    [isMobile, setOpenMobile]
  );

  // Base UI focuses the first link when the drawer opens, and a link focused
  // from script gets its keyboard ring on a tap. Park focus on the drawer so
  // the ring only appears once someone presses Tab.
  const parkFocus = (element: HTMLElement | null) => {
    if (isMobile) {
      element?.focus({ preventScroll: true });
    }
  };

  return (
    <Sidebar
      collapsible="icon"
      side={direction === "rtl" ? "right" : "left"}
      variant="inset"
    >
      <NavBadgesLive />
      <div className="sr-only outline-none" ref={parkFocus} tabIndex={-1} />
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton
              render={<Link href={home()} prefetch />}
              size="lg"
            >
              <AppLogo />
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <div className="flex min-h-0 flex-1 flex-col gap-2 overflow-y-auto">
        <SidebarContent className="scroll-fade-y">
          <NavMain items={filteredMenu} />
        </SidebarContent>
      </div>

      <SidebarFooter>
        <SidebarNudges />
        <NavUser />
      </SidebarFooter>
    </Sidebar>
  );
}
