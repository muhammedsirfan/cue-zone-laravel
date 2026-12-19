import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { Bell } from "lucide-react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { Nudge } from "@/components/x/nudges/nudge";

const sidebar = vi.hoisted(() => ({ isMobile: false, state: "expanded" }));
const hooks = vi.hoisted(() => ({
  install: null as Nudge | null,
  push: null as Nudge | null,
}));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock("@/components/shadcn/ui/sidebar", () => {
  const Passthrough = ({ children }: { children?: unknown }) => children;

  return {
    SidebarMenu: Passthrough,
    SidebarMenuButton: (props: Record<string, unknown>) => (
      <button type="button" {...props} />
    ),
    SidebarMenuItem: Passthrough,
    useSidebar: () => sidebar,
  };
});

vi.mock("@/components/x/pwa/install-nudge", () => ({
  useInstallNudge: () => hooks.install,
}));
vi.mock("@/components/x/push/push-nudge", () => ({
  usePushNudge: () => hooks.push,
}));

const { SidebarNudges } = await import("../sidebar-nudges");

function makeNudge(id: string, title: string): Nudge {
  return {
    actions: <button type="button">{`${title} action`}</button>,
    description: `${title} description`,
    dismiss: vi.fn(),
    icon: Bell,
    id,
    title,
  };
}

describe("SidebarNudges", () => {
  beforeEach(() => {
    hooks.install = makeNudge("pwa-install", "Install the app");
    hooks.push = makeNudge("push-opt-in", "Turn on notifications");
  });

  afterEach(() => {
    sidebar.isMobile = false;
    sidebar.state = "expanded";
  });

  it("renders nothing without nudges", () => {
    hooks.install = null;
    hooks.push = null;

    const { container } = render(<SidebarNudges />);

    expect(container).toBeEmptyDOMElement();
  });

  it("shows the first nudge with a dot per nudge", () => {
    render(<SidebarNudges />);

    expect(screen.getByText("Install the app")).toBeInTheDocument();
    expect(screen.queryByText("Turn on notifications")).not.toBeInTheDocument();
    expect(screen.getByLabelText("1 of 2")).toHaveAttribute(
      "aria-current",
      "true"
    );
    expect(screen.getByLabelText("2 of 2")).toBeInTheDocument();
  });

  it("shows no dots for a single nudge", () => {
    hooks.push = null;

    render(<SidebarNudges />);

    expect(screen.queryByLabelText("1 of 1")).not.toBeInTheDocument();
  });

  it("switches nudge when a dot is clicked", async () => {
    render(<SidebarNudges />);

    await userEvent.click(screen.getByLabelText("2 of 2"));

    expect(
      await screen.findByText("Turn on notifications")
    ).toBeInTheDocument();
  });

  it("dismisses through the nudge", async () => {
    render(<SidebarNudges />);

    await userEvent.click(screen.getByLabelText("Dismiss"));

    expect(hooks.install?.dismiss).toHaveBeenCalledTimes(1);
  });

  it("collapses into a bell that opens every nudge", async () => {
    sidebar.state = "collapsed";

    render(<SidebarNudges />);

    expect(screen.queryByText("Install the app")).not.toBeInTheDocument();

    await userEvent.click(screen.getByLabelText("Suggestions (2)"));

    expect(await screen.findByText("Install the app")).toBeInTheDocument();
    expect(screen.getByText("Turn on notifications")).toBeInTheDocument();
  });

  it("keeps the card on a phone even when the desktop rail is collapsed", () => {
    sidebar.state = "collapsed";
    sidebar.isMobile = true;

    render(<SidebarNudges />);

    expect(screen.getByText("Install the app")).toBeInTheDocument();
  });
});
