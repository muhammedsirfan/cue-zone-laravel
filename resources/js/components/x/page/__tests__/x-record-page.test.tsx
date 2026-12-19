import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const routerReplace = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/react", () => ({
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
  router: { on: () => () => undefined, replace: routerReplace, visit: vi.fn() },
  usePage: () => ({
    props: { auth: { panel: "admin", user: { id: 1 } } },
    url: "/admin/products/abc",
  }),
}));

vi.mock("@/lib/navigation-trail", async (importOriginal) => ({
  ...(await importOriginal<typeof import("@/lib/navigation-trail")>()),
  projectTrail: () => [],
}));

const { XRecordPage } = await import("../x-record-page");
const { readRecents } = await import("@/lib/recent-items");

const tabs = [
  { content: <p>details body</p>, label: "Details", value: "details" },
  {
    content: <p>history body</p>,
    count: 3,
    label: "History",
    value: "history",
  },
];

beforeEach(() => {
  routerReplace.mockClear();
  localStorage.clear();
});

describe("XRecordPage", () => {
  it("records itself as a recent record", () => {
    window.history.replaceState({}, "", "/admin/products/abc");
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    expect(readRecents({ panel: "admin", userId: 1 })).toEqual([
      expect.objectContaining({
        kind: "record",
        title: "Runner",
        url: "/admin/products/abc",
      }),
    ]);
  });

  it("opens the tab the url names", () => {
    window.history.replaceState({}, "", "/products/abc?section=history");
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    expect(screen.getByText("history body")).toBeInTheDocument();
  });

  it("falls back to the first tab when the url names an unknown one", () => {
    window.history.replaceState({}, "", "/products/abc?section=nonsense");
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    expect(screen.getByText("details body")).toBeInTheDocument();
  });

  it("keeps the query string when the tab changes", async () => {
    window.history.replaceState({}, "", "/products/abc?sort=-name&page=2");
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    await userEvent.click(screen.getByRole("tab", { name: /History/u }));

    expect(routerReplace).toHaveBeenCalledWith(
      expect.objectContaining({
        url: "/products/abc?sort=-name&page=2&section=history",
      })
    );
  });

  it("keeps a table's tab[...] params and renders no nested main", async () => {
    window.history.replaceState(
      {},
      "",
      "/products/abc?tab%5Bstatus%5D=1&sort=-name"
    );
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    await userEvent.click(screen.getByRole("tab", { name: /History/u }));

    const [call] = routerReplace.mock.calls.at(-1) as [{ url: string }];
    const params = new URLSearchParams(call.url.split("?")[1]);

    expect(params.get("tab[status]")).toBe("1");
    expect(params.get("section")).toBe("history");
    expect(screen.queryByRole("main")).toBeNull();
  });

  it("puts the rail before the tabs in the DOM", () => {
    window.history.replaceState({}, "", "/products/abc");
    render(<XRecordPage heading="Runner" rail={<p>rail</p>} tabs={tabs} />);

    const rail = screen.getByText("rail");
    const tab = screen.getByRole("tab", { name: "Details" });

    expect(rail.compareDocumentPosition(tab)).toBe(
      Node.DOCUMENT_POSITION_FOLLOWING
    );
  });

  it("draws the lead above and the footer below the tabs", () => {
    window.history.replaceState({}, "", "/products/abc");
    render(
      <XRecordPage
        footer={<p>footer</p>}
        heading="Runner"
        lead={<p>lead</p>}
        rail={<p>rail</p>}
        tabs={tabs}
      />
    );

    const tab = screen.getByRole("tab", { name: "Details" });

    expect(
      screen.getByText("lead").compareDocumentPosition(screen.getByText("rail"))
    ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    expect(tab.compareDocumentPosition(screen.getByText("footer"))).toBe(
      Node.DOCUMENT_POSITION_FOLLOWING
    );
  });

  it("puts the rail after the tabs on a phone when asked", () => {
    window.history.replaceState({}, "", "/products/abc");
    render(
      <XRecordPage
        heading="Runner"
        rail={<p>rail</p>}
        railAfterTabs
        tabs={tabs}
      />
    );

    expect(screen.getByText("rail").closest("aside")).toHaveClass("order-last");
  });

  it("scrolls the tab list sideways only, at every width", () => {
    window.history.replaceState({}, "", "/products/abc");
    render(<XRecordPage heading="Runner" tabs={tabs} />);

    const scroller = screen.getByRole("tablist").parentElement;

    expect(scroller).toHaveClass("overflow-x-auto", "overflow-y-hidden");
    expect(screen.getByRole("tablist")).not.toHaveClass("flex-wrap");
    expect(screen.getByRole("tablist")).toHaveClass("h-auto");
    expect(screen.getByRole("tab", { name: "Details" })).toHaveClass(
      "flex-none"
    );
  });

  it("shows a badge for a zero count", () => {
    window.history.replaceState({}, "", "/products/abc");
    render(
      <XRecordPage
        heading="Runner"
        tabs={[{ content: <p>x</p>, count: 0, label: "History", value: "h" }]}
      />
    );

    expect(
      screen.getByRole("tab", { name: /History\s*0/u })
    ).toBeInTheDocument();
  });
});
