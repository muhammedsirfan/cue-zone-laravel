import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { XBreadcrumbItem } from "../x-breadcrumbs";

const panel = { current: "admin" as string | null };

// The panel registry is project-owned; this stands in for it so the test
// does not depend on which panels a project happens to define.
vi.mock("@/config/panels", () => ({
  defaultPanel: "admin",
  panelRoutes: {
    admin: {
      dashboard: () => ({ url: "/admin/dashboard" }),
      roles: {},
      users: {},
    },
    warehouse: {
      dashboard: () => ({ url: "/warehouse/dashboard" }),
      roles: {},
      users: {},
    },
  },
}));

vi.mock("@inertiajs/react", () => ({
  Link: ({ href, children }: { href: string; children?: ReactNode }) => (
    <a href={href}>{children}</a>
  ),
  router: { on: () => () => undefined },
  usePage: () => ({
    props: { auth: { panel: panel.current } },
    url: "/admin/products",
  }),
}));

const { XBreadcrumbs } = await import("../x-breadcrumbs");

beforeEach(() => {
  panel.current = "admin";
});

describe("XBreadcrumbs", () => {
  // There is no unprefixed `/dashboard` route — hardcoding one 404s for
  // every user, which is exactly the regression this guards.
  it.each([
    ["admin", "/admin/dashboard"],
    ["warehouse", "/warehouse/dashboard"],
  ] as const)("points the root at the %s panel dashboard", (which, href) => {
    panel.current = which;

    render(<XBreadcrumbs items={[{ label: "Products" }]} />);

    expect(screen.getByRole("link", { name: "Dashboard" })).toHaveAttribute(
      "href",
      href
    );
  });

  it("marks the last item as the current page rather than a navigable link", () => {
    render(<XBreadcrumbs items={[{ label: "Products" }]} />);

    // BreadcrumbPage is a span with role="link" + aria-current, so assert on
    // the ARIA contract and the absence of an href rather than the role.
    const current = screen.getByText("Products");

    expect(current).toHaveAttribute("aria-current", "page");
    expect(current).not.toHaveAttribute("href");
    expect(current.tagName).not.toBe("A");
  });

  it("links every item before the last one", () => {
    const items: XBreadcrumbItem[] = [
      { href: "/admin/products", label: "Products" },
      { label: "Edit" },
    ];

    render(<XBreadcrumbs items={items} />);

    expect(screen.getByRole("link", { name: "Products" })).toHaveAttribute(
      "href",
      "/admin/products"
    );
  });

  it("collapses the middle into a menu past three entries", () => {
    const items: XBreadcrumbItem[] = [
      { href: "/a", label: "A" },
      { href: "/b", label: "B" },
      { href: "/c", label: "C" },
      { label: "D" },
    ];

    render(<XBreadcrumbs items={items} />);

    // Dashboard + 4 = 5, so B and C fold into the ellipsis menu.
    expect(screen.getByText("Toggle menu")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Dashboard" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "C" })).toBeInTheDocument();
    expect(screen.getByText("D")).toBeInTheDocument();
  });

  it("compact falls back to the nearest ancestor that has a link", () => {
    render(
      <XBreadcrumbs
        compact
        items={[{ label: "Settings" }, { label: "Password" }]}
      />
    );

    expect(screen.getByRole("link", { name: "Dashboard" })).toHaveAttribute(
      "href",
      "/admin/dashboard"
    );
    expect(screen.queryByText("Settings")).toBeNull();
  });

  it("drops the last crumb when it repeats the page title", () => {
    render(
      <XBreadcrumbs
        currentTitle="Edit"
        items={[
          { href: "/admin/products", label: "Products" },
          { label: "Edit" },
        ]}
      />
    );

    expect(screen.getByRole("link", { name: "Products" })).toBeVisible();
    expect(screen.queryByText("Edit")).toBeNull();
  });

  it("renders nothing when only the title itself would be left", () => {
    const { container } = render(
      <XBreadcrumbs currentTitle="Dashboard" items={[{ label: "Dashboard" }]} />
    );

    expect(container).toBeEmptyDOMElement();
  });
});
