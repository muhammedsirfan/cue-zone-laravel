import { act, render, screen, within } from "@testing-library/react";
import { createPortal } from "react-dom";
import { afterEach, describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Head: () => null,
    Link: ({
      href,
      children,
      ...rest
    }: {
      href: string;
      children: React.ReactNode;
    }) => (
      <a href={href} {...rest}>
        {children}
      </a>
    ),
    router: { on: () => () => undefined, visit: vi.fn() },
    usePage: () => ({
      props: {
        auth: { panel: "admin", user: { id: 1 } },
        translations: englishTranslations,
      },
      url: "/admin/products/create",
    }),
  };
});

const viewport = vi.hoisted(() => ({ mobile: false }));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => viewport.mobile }));

const previous = vi.hoisted(() => ({
  entry: undefined as { path: string; url: string } | undefined,
}));

vi.mock("@/lib/navigation-trail", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/navigation-trail")>()),
  projectTrail: () =>
    previous.entry
      ? [previous.entry, { path: "/current", url: "/current" }]
      : [],
}));

const { XPage } = await import("../x-page");
const { readRecents } = await import("@/lib/recent-items");
const { useXPageHeading, useXPageSlots } = await import("../x-page-context");

function PortalProbe() {
  const slots = useXPageSlots();
  useXPageHeading({ title: "Lent title" });

  return slots?.actions
    ? createPortal(<button type="button">Save</button>, slots.actions)
    : null;
}

describe("XPage", () => {
  afterEach(() => {
    localStorage.clear();
    previous.entry = undefined;
    viewport.mobile = false;
  });

  it("records its resolved heading as a recent page", () => {
    render(
      <XPage heading="New product">
        <p>body</p>
      </XPage>
    );

    expect(readRecents({ panel: "admin", userId: 1 })).toEqual([
      expect.objectContaining({
        kind: "page",
        title: "New product",
        url: "/admin/products/create",
      }),
    ]);
  });

  it("records a heading lent by its body once it is known", () => {
    render(
      <XPage>
        <PortalProbe />
      </XPage>
    );

    expect(
      readRecents({ panel: "admin", userId: 1 }).map((item) => item.title)
    ).toEqual(["Lent title"]);
  });

  it("records nothing while it has no title", () => {
    render(
      <XPage>
        <p>body</p>
      </XPage>
    );

    expect(readRecents({ panel: "admin", userId: 1 })).toEqual([]);
  });

  it("shows only the parent crumb on a phone", () => {
    viewport.mobile = true;
    render(
      <XPage
        breadcrumbs={[
          { href: "/admin/products", label: "Products" },
          { href: "/admin/products/1", label: "Runner" },
          { label: "Edit" },
        ]}
      >
        <p>body</p>
      </XPage>
    );
    const header = within(screen.getByRole("banner"));
    expect(header.getByRole("link", { name: "Runner" })).toBeInTheDocument();
    expect(header.queryByText("Products")).toBeNull();
    expect(header.queryByText("Dashboard")).toBeNull();
  });

  it("compacts the header once the scroll container scrolls on a phone", () => {
    viewport.mobile = true;
    render(
      <div data-testid="scroller" style={{ overflowY: "auto" }}>
        <XPage heading="Products">
          <p>body</p>
        </XPage>
      </div>
    );
    const header = screen.getByRole("banner");
    const scroller = screen.getByTestId("scroller");
    expect(header).toHaveAttribute("data-compact", "false");
    act(() => {
      scroller.scrollTop = 120;
      scroller.dispatchEvent(new Event("scroll"));
    });
    expect(header).toHaveAttribute("data-compact", "true");
    act(() => {
      scroller.scrollTop = 0;
      scroller.dispatchEvent(new Event("scroll"));
    });
    expect(header).toHaveAttribute("data-compact", "false");
  });

  it("compacts through a wrapper that only clips horizontally", () => {
    viewport.mobile = true;
    render(
      <div data-testid="scroller" style={{ overflowY: "auto" }}>
        <div style={{ overflowX: "hidden" }}>
          <XPage heading="Products">
            <p>body</p>
          </XPage>
        </div>
      </div>
    );
    const scroller = screen.getByTestId("scroller");
    act(() => {
      scroller.scrollTop = 120;
      scroller.dispatchEvent(new Event("scroll"));
    });
    expect(screen.getByRole("banner")).toHaveAttribute("data-compact", "true");
  });

  it("ignores scrolling inside the page body", () => {
    viewport.mobile = true;
    render(
      <XPage heading="Products">
        <div data-testid="inner" style={{ overflowY: "auto" }}>
          body
        </div>
      </XPage>
    );
    const inner = screen.getByTestId("inner");
    act(() => {
      inner.scrollTop = 120;
      inner.dispatchEvent(new Event("scroll"));
    });
    expect(screen.getByRole("banner")).toHaveAttribute("data-compact", "false");
  });

  it("does not compact on desktop", () => {
    render(
      <div data-testid="scroller" style={{ overflowY: "auto" }}>
        <XPage heading="Products">
          <p>body</p>
        </XPage>
      </div>
    );
    const scroller = screen.getByTestId("scroller");
    act(() => {
      scroller.scrollTop = 120;
      scroller.dispatchEvent(new Event("scroll"));
    });
    expect(screen.getByRole("banner")).toHaveAttribute("data-compact", "false");
  });

  it("renders a sticky header", () => {
    render(
      <XPage heading="Products">
        <p>body</p>
      </XPage>
    );
    expect(screen.getByRole("banner").className).toContain("sticky");
  });

  it("lets a child portal buttons into the header and lend a title", async () => {
    render(
      <XPage>
        <PortalProbe />
      </XPage>
    );
    const header = screen.getByRole("banner");
    expect(
      await screen.findByRole("button", { name: "Save" })
    ).toBeInTheDocument();
    expect(header).toContainElement(
      screen.getByRole("button", { name: "Save" })
    );
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Lent title"
    );
  });

  it("prefers the page heading over a lent one", () => {
    render(
      <XPage heading="Own">
        <PortalProbe />
      </XPage>
    );
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent("Own");
  });

  it("prefers the page title over a lent one", () => {
    render(
      <XPage title="Settings">
        <PortalProbe />
      </XPage>
    );
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Settings"
    );
  });

  it("shows a back link to the nearest breadcrumb above the page", () => {
    render(
      <XPage
        breadcrumbs={[
          { href: "/admin/products", label: "Products" },
          { label: "Add" },
        ]}
      >
        <p>body</p>
      </XPage>
    );
    expect(screen.getByRole("button", { name: "Back" })).toHaveAttribute(
      "href",
      "/admin/products"
    );
  });

  it("sends Back to the previous trail entry", () => {
    previous.entry = {
      path: "/admin/categories/shoes",
      url: "/admin/categories/shoes",
    };
    render(
      <XPage
        breadcrumbs={[
          { href: "/admin/products", label: "Products" },
          { label: "Runner" },
        ]}
      >
        <p>body</p>
      </XPage>
    );
    previous.entry = undefined;
    expect(screen.getByRole("button", { name: "Back" })).toHaveAttribute(
      "href",
      "/admin/categories/shoes"
    );
  });

  it("hides the back link when back is false", () => {
    render(
      <XPage
        back={false}
        breadcrumbs={[{ href: "/a", label: "A" }, { label: "B" }]}
      >
        <p>body</p>
      </XPage>
    );
    expect(screen.queryByRole("button", { name: "Back" })).toBeNull();
  });

  it("renders badges beside the title", () => {
    render(
      <XPage badges={<span>Draft</span>} heading="Order">
        <p>body</p>
      </XPage>
    );
    expect(screen.getByText("Draft")).toBeInTheDocument();
  });

  it("drops the meta line while the header is compact", () => {
    viewport.mobile = true;
    render(
      <div data-testid="scroller" style={{ overflowY: "auto" }}>
        <XPage heading="Products" meta={<span>Juffair</span>}>
          <p>body</p>
        </XPage>
      </div>
    );
    expect(screen.getByText("Juffair")).toBeInTheDocument();
    act(() => {
      const scroller = screen.getByTestId("scroller");
      scroller.scrollTop = 120;
      scroller.dispatchEvent(new Event("scroll"));
    });
    expect(screen.queryByText("Juffair")).toBeNull();
  });

  it("renders an icon before the title and meta under the description", () => {
    viewport.mobile = true;
    render(
      <XPage
        description="Open ticket"
        heading="TK-1"
        icon={<svg data-testid="entity-icon" />}
        meta={<span>Juffair</span>}
      >
        <p>body</p>
      </XPage>
    );
    const header = within(screen.getByRole("banner"));
    const description = header.getByText("Open ticket");
    const meta = header.getByText("Juffair");

    expect(header.getByTestId("entity-icon")).toBeInTheDocument();
    expect(description.nextElementSibling).toBe(meta.parentElement);
    expect(header.getByRole("heading", { level: 1 })).toHaveTextContent("TK-1");
  });
});
