import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});
vi.mock("../app-header-right", () => ({ AppHeaderRight: () => null }));
vi.mock("../app-header-search", () => ({ default: () => null }));

const { SidebarProvider } = await import("@/components/shadcn/ui/sidebar");
const { AppSidebarHeader } = await import("../app-sidebar-header");

describe("AppSidebarHeader", () => {
  it("sizes the sidebar trigger like the header's other icon buttons", () => {
    render(
      <SidebarProvider>
        <AppSidebarHeader />
      </SidebarProvider>
    );

    const trigger = screen.getByRole("button", { name: "Toggle sidebar" });
    expect(trigger.className).toContain("size-8");
    expect(trigger.className).not.toContain("size-7");
  });
});
