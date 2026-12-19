import { render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { AppConfig } from "@/types";

const settings: AppConfig = {
  menu: {
    display: { appName: false, logo: true },
    logo: { className: "h-8 w-auto", path: "/logo.svg" },
  },
  themeColor: "#C94332",
  title: "App",
};

vi.mock("@/config/app", () => ({ AppSettings: settings }));

const { default: AppLogo } = await import("../app-logo");

afterEach(() => {
  settings.menu = {
    display: { appName: false, logo: true },
    logo: { className: "h-8 w-auto", path: "/logo.svg" },
  };
});

describe("AppLogo", () => {
  it("renders one logo with no collapse classes by default", () => {
    render(<AppLogo />);

    const logos = screen.getAllByRole("img");

    expect(logos).toHaveLength(1);
    expect(logos[0].getAttribute("src")).toBe("/logo.svg");
    expect(logos[0].className).not.toContain("group-data-");
  });

  it("swaps in the collapsed logo when the sidebar collapses to icons", () => {
    settings.menu = {
      ...settings.menu,
      collapsedLogo: { className: "size-8", path: "/logo-mark.svg" },
    };

    render(<AppLogo />);

    const [full, mark] = screen.getAllByRole("img");

    expect(full.getAttribute("src")).toBe("/logo.svg");
    expect(full.className).toContain("group-data-[collapsible=icon]:hidden");
    expect(mark.getAttribute("src")).toBe("/logo-mark.svg");
    expect(mark.className).toContain("hidden");
    expect(mark.className).toContain("group-data-[collapsible=icon]:block");
    expect(mark.className).toContain("size-8");
  });

  it("ignores a collapsed logo without a path", () => {
    settings.menu = {
      ...settings.menu,
      collapsedLogo: { className: "size-8" },
    };

    render(<AppLogo />);

    expect(screen.getAllByRole("img")).toHaveLength(1);
  });
});
