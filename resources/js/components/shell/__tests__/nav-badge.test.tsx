import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { SidebarProvider } from "@/components/shadcn/ui/sidebar";
import { badgeText, NavBadge, NavBadgesLive } from "../nav-badge";

vi.mock("@/hooks/use-ability", () => ({
  useAbility: () => ({ can: () => true }),
}));
vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

vi.mock("@inertiajs/react", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@inertiajs/react")>()),
  usePage: () => ({
    props: {
      translations: {
        ui: {
          nav: {
            badge_attention: ":item needs attention",
            badge_count: ":item, :count need action",
          },
        },
      },
    },
  }),
}));

describe("badgeText", () => {
  it("caps large counts at 99+", () => {
    expect(badgeText(7)).toBe("7");
    expect(badgeText(99)).toBe("99");
    expect(badgeText(100)).toBe("99+");
  });

  it("turns an attention flag into a dot", () => {
    expect(badgeText(true)).toBeNull();
  });
});

describe("NavBadge", () => {
  it("shows the count and names it for screen readers", () => {
    render(
      <SidebarProvider>
        <NavBadge title="Tickets" value={140} />
      </SidebarProvider>
    );

    expect(screen.getByText("Tickets, 99+ need action")).toHaveClass("sr-only");
    expect(document.querySelector("[data-badge]")).toHaveAttribute(
      "data-badge",
      "99+"
    );
  });

  it("draws a dot for an attention flag", () => {
    render(
      <SidebarProvider>
        <NavBadge title="SMS" value={true} />
      </SidebarProvider>
    );

    expect(screen.getByText("SMS needs attention")).toBeInTheDocument();
    expect(document.querySelector("[data-badge]")).toHaveAttribute(
      "data-badge",
      "dot"
    );
  });

  it("renders nothing when the item has no work", () => {
    const { container } = render(
      <SidebarProvider>
        <NavBadge title="Payments" value={undefined} />
      </SidebarProvider>
    );

    expect(container.querySelector("[data-badge]")).toBeNull();
  });
});

describe("NavBadgesLive", () => {
  it("renders nothing when a project names no entities", () => {
    const { container } = render(<NavBadgesLive />);

    expect(container).toBeEmptyDOMElement();
  });
});
