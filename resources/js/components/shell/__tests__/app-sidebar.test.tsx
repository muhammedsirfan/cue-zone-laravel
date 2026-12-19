import { render } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";

const setOpenMobile = vi.fn();
const unsubscribe = vi.fn();
const on = vi.fn((_event: string, _callback: () => void) => unsubscribe);
let isMobile = true;

vi.mock("@inertiajs/react", () => ({
  Link: ({ children }: { children?: unknown }) => children,
  router: { on },
}));

vi.mock("@/components/shadcn/ui/sidebar", () => {
  const Passthrough = ({ children }: { children?: unknown }) => children;

  return {
    Sidebar: Passthrough,
    SidebarContent: Passthrough,
    SidebarFooter: Passthrough,
    SidebarHeader: Passthrough,
    SidebarMenu: Passthrough,
    SidebarMenuButton: Passthrough,
    SidebarMenuItem: Passthrough,
    useSidebar: () => ({ isMobile, openMobile: true, setOpenMobile }),
  };
});

vi.mock("@/components/shell/nav-badge", () => ({ NavBadgesLive: () => null }));
vi.mock("@/components/shell/nav-main", () => ({ NavMain: () => null }));
vi.mock("@/components/shell/nav-user", () => ({ NavUser: () => null }));
vi.mock("@/components/shell/sidebar-nudges", () => ({
  SidebarNudges: () => null,
}));
vi.mock("@/components/shell/app-logo", () => ({ default: () => null }));
vi.mock("@/hooks/use-nav-items", () => ({ useNavItems: () => [] }));
vi.mock("@/generated/routes", () => ({ home: () => "/" }));

const { AppSidebar } = await import("../app-sidebar");

afterEach(() => {
  vi.clearAllMocks();
  isMobile = true;
});

function finishVisit() {
  expect(on).toHaveBeenCalledWith("navigate", expect.any(Function));
  on.mock.calls[0][1]();
}

describe("AppSidebar", () => {
  it("closes the mobile sidebar when a visit finishes", () => {
    render(<AppSidebar />);

    expect(setOpenMobile).not.toHaveBeenCalled();

    finishVisit();

    expect(setOpenMobile).toHaveBeenCalledWith(false);
  });

  it("leaves the desktop sidebar as it is", () => {
    isMobile = false;
    render(<AppSidebar />);

    finishVisit();

    expect(setOpenMobile).not.toHaveBeenCalled();
  });

  it("stops listening for navigations when unmounted", () => {
    const { unmount } = render(<AppSidebar />);

    unmount();

    expect(unsubscribe).toHaveBeenCalledTimes(1);
  });

  it("focuses the drawer, not the logo link, when it opens on a phone", () => {
    render(<AppSidebar />);

    expect(document.activeElement).toHaveAttribute("tabindex", "-1");
  });

  it("does not steal focus on desktop", () => {
    isMobile = false;
    render(<AppSidebar />);

    expect(document.activeElement).toBe(document.body);
  });
});
