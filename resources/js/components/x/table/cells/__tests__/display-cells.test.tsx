import { render, screen } from "@testing-library/react";
import { HardHat, Hash, Lock, Phone, UserRound } from "lucide-react";
import { describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";

vi.mock("@inertiajs/react", () => ({
  Link: ({
    children,
    href,
    ...rest
  }: {
    children?: React.ReactNode;
    href: string;
  }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { on: vi.fn() },
  usePage: () => ({ props: { translations: englishTranslations } }),
}));

const { CardLayoutContext } = await import(
  "@/components/vendor/data-table/data-table-cards"
);
const { IdentityCell } = await import("../identity-cell");
const { MetaLineCell } = await import("../meta-line-cell");
const { StatusCell } = await import("../status-cell");
const { PeopleCell } = await import("../people-cell");
const { MoneyCell } = await import("../money-cell");
const { ProgressCell } = await import("../progress-cell");
const { DateTimeCell } = await import("../date-time-cell");

const inCard = (node: React.ReactNode) =>
  render(<CardLayoutContext.Provider value>{node}</CardLayoutContext.Provider>);

describe("IdentityCell", () => {
  it("links the title only when given an href", () => {
    const { rerender } = render(<IdentityCell title="TKT-1" />);
    expect(screen.queryByRole("link")).not.toBeInTheDocument();

    rerender(<IdentityCell href="/admin/tickets/1" title="TKT-1" />);
    expect(screen.getByRole("link", { name: "TKT-1" })).toHaveAttribute(
      "href",
      "/admin/tickets/1"
    );
  });

  it("truncates with the full title as a tooltip, unless told not to", () => {
    const { rerender } = render(<IdentityCell title="A long name" />);
    expect(screen.getByText("A long name")).toHaveAttribute(
      "title",
      "A long name"
    );
    expect(screen.getByText("A long name")).toHaveClass("truncate");

    rerender(<IdentityCell title="A long name" truncate={false} />);
    expect(screen.getByText("A long name")).not.toHaveAttribute("title");
  });

  it("renders the icon decoratively, the badge and a mono subline", () => {
    const { container } = render(
      <IdentityCell
        badge={<span>Free</span>}
        icon={Hash}
        monoSubline
        subline="AB-12"
        title="Plan"
      />
    );

    expect(container.querySelector("svg")).toHaveAttribute(
      "aria-hidden",
      "true"
    );
    expect(screen.getByText("Free")).toBeInTheDocument();
    expect(screen.getByText("AB-12")).toHaveClass("font-mono");
  });

  it("prefers an avatar over the icon and drops the subline in a card", () => {
    inCard(
      <IdentityCell
        avatar={<span>AV</span>}
        icon={Hash}
        subline="hidden line"
        title="Ada"
      />
    );

    expect(screen.getByText("AV")).toBeInTheDocument();
    expect(screen.queryByText("hidden line")).not.toBeInTheDocument();
  });

  it("shows the card subline under the title on a phone card only", () => {
    const { unmount } = render(
      <IdentityCell cardSubline={<span>Gold</span>} title="Ada" />
    );
    expect(screen.queryByText("Gold")).not.toBeInTheDocument();
    unmount();

    inCard(<IdentityCell cardSubline={<span>Gold</span>} title="Ada" />);
    expect(screen.getByText("Gold")).toBeInTheDocument();
  });
});

describe("MetaLineCell", () => {
  it("names each icon with sr-only text and a tooltip", () => {
    render(
      <MetaLineCell items={[{ icon: Phone, label: "Phone", value: "123" }]} />
    );

    expect(screen.getByText("Phone:", { exact: false })).toHaveClass("sr-only");
    expect(screen.getByText("123").closest("[title]")).toHaveAttribute(
      "title",
      "Phone"
    );
  });

  it("skips empty values and renders nothing when all are empty", () => {
    const { container, rerender } = render(
      <MetaLineCell
        items={[
          { icon: Phone, label: "Phone", value: null },
          { icon: Hash, label: "Ref", value: "R-1" },
          { icon: Lock, label: "Lock", value: "" },
        ]}
      />
    );
    expect(screen.queryByText("Phone:", { exact: false })).toBeNull();
    expect(screen.getByText("R-1")).toBeInTheDocument();

    rerender(
      <MetaLineCell
        items={[{ icon: Phone, label: "Phone", value: undefined }]}
      />
    );
    expect(container).toBeEmptyDOMElement();
  });

  it("does not wrap by default and wraps on request", () => {
    const items = [{ icon: Hash, label: "Ref", value: "R-1" }];
    const { container, rerender } = render(<MetaLineCell items={items} />);
    expect(container.firstElementChild).toHaveClass("truncate");

    rerender(<MetaLineCell items={items} wrap />);
    expect(container.firstElementChild).not.toHaveClass("truncate");
  });

  it("wraps long values instead of truncating inside a phone card", () => {
    inCard(
      <MetaLineCell
        items={[{ icon: Hash, label: "Ref", value: "very.long@example.com" }]}
      />
    );

    const line = screen.getByText("very.long@example.com").closest("[title]");
    expect(line).toHaveClass("break-all");
    expect(line?.parentElement).toHaveClass("whitespace-normal");
    expect(line?.parentElement).not.toHaveClass("truncate");
  });

  it("folds the rest into +N and lists them in its title", () => {
    render(
      <MetaLineCell
        items={[
          { icon: Hash, label: "Ref", value: "R-1" },
          { icon: Phone, label: "Phone", value: "123" },
          { icon: Lock, label: "Lock", value: "yes" },
        ]}
        maxItems={1}
      />
    );

    expect(screen.getByText(": Phone: 123, Lock: yes")).toHaveClass("sr-only");
    expect(screen.getByText("+2", { exact: false })).toHaveAttribute(
      "title",
      "Phone: 123, Lock: yes"
    );
    expect(screen.queryByText("123")).not.toBeInTheDocument();
  });
});

describe("StatusCell", () => {
  it("shows the badge with its tone, flag chips with names, and a sub line", () => {
    render(
      <StatusCell
        flags={[{ icon: Lock, label: "Locked", tone: "danger" }]}
        label="Active"
        sub="since May"
        tone="success"
      />
    );

    expect(screen.getByText("Active")).toHaveAttribute("data-tone", "success");
    expect(screen.getByText("Locked")).toHaveClass("sr-only");
    expect(screen.getByText("since May")).toBeInTheDocument();
  });

  it("renders only the badge without flags or sub", () => {
    const { container } = render(<StatusCell label="Open" tone="warning" />);

    expect(container.querySelector("svg")).toBeNull();
  });
});

describe("PeopleCell", () => {
  it("links a person only when an href is sent", () => {
    render(
      <PeopleCell
        people={[
          { caption: "assigned", href: "/e/1", icon: HardHat, name: "Omar" },
          { icon: UserRound, name: "Sara" },
        ]}
      />
    );

    expect(screen.getByRole("link", { name: "Omar" })).toHaveAttribute(
      "href",
      "/e/1"
    );
    expect(screen.getByText("Sara")).not.toHaveAttribute("href");
    expect(screen.getAllByRole("link")).toHaveLength(1);
    expect(screen.getByText("assigned")).toBeInTheDocument();
  });

  it("shows an avatar instead of the icon, and a badge after the name", () => {
    const { container } = render(
      <PeopleCell
        people={[
          {
            avatar: <span data-testid="avatar" />,
            badge: <span>Gold</span>,
            icon: HardHat,
            name: "Omar",
          },
        ]}
      />
    );

    expect(screen.getByTestId("avatar")).toBeInTheDocument();
    expect(container.querySelector("svg")).toBeNull();
    expect(screen.getByText("Gold")).toBeInTheDocument();
  });

  it("puts a muted subline under the name", () => {
    render(
      <PeopleCell
        people={[{ name: "Omar", subline: <span>Gold plan</span> }]}
      />
    );

    const subline = screen.getByText("Gold plan");

    expect(subline.compareDocumentPosition(screen.getByText("Omar"))).toBe(
      Node.DOCUMENT_POSITION_PRECEDING
    );
  });

  it("lets the name wrap in a phone card and truncate elsewhere", () => {
    const people = [{ icon: UserRound, name: "A very long customer name" }];
    const { unmount } = render(<PeopleCell people={people} />);
    expect(screen.getByText("A very long customer name")).toHaveClass(
      "truncate"
    );
    unmount();

    inCard(<PeopleCell people={people} />);
    expect(screen.getByText("A very long customer name")).not.toHaveClass(
      "truncate"
    );
  });

  it("puts the badge under the name in a phone card, and wraps it when tight elsewhere", () => {
    const people = [
      { badge: <span>Gold</span>, name: "A very long customer name" },
    ];
    const { container, unmount } = render(<PeopleCell people={people} />);
    expect(container.querySelector(".flex-wrap")).not.toHaveClass("flex-col");
    expect(screen.getByText("A very long customer name")).toHaveClass(
      "max-w-full",
      "truncate"
    );
    unmount();

    const card = inCard(<PeopleCell people={people} />);
    expect(card.container.querySelector(".flex-wrap")).toHaveClass(
      "flex-col",
      "items-start"
    );
  });

  it("shows the muted empty label when the list is empty", () => {
    render(<PeopleCell emptyLabel="Unassigned" people={[]} />);

    expect(screen.getByText("Unassigned")).toHaveClass("text-muted-foreground");
  });
});

describe("MoneyCell", () => {
  it("shows the API string as is with the currency, aligned to the end", () => {
    const { container } = render(
      <MoneyCell amount="12.500" caption="VAT 10%" currency="BHD" />
    );

    expect(container.textContent).toContain("12.500 BHD");
    expect(screen.getByText("VAT 10%")).toBeInTheDocument();
    expect(container.firstElementChild).toHaveClass(
      "items-end",
      "tabular-nums"
    );
  });

  it("keeps each caption part on one line, wrapping only between parts", () => {
    const { container } = render(
      <MoneyCell amount="100.000" caption={["Subtotal 90.909", "VAT 9.091"]} />
    );

    expect(container.textContent).toContain("Subtotal 90.909\u00a0· VAT 9.091");
    expect(screen.getByText("VAT 9.091")).toHaveClass("whitespace-nowrap");
    expect(screen.getByText("Subtotal 90.909")).toHaveClass(
      "whitespace-nowrap"
    );
  });

  it("strikes the regular price with a spoken label", () => {
    const { container } = render(<MoneyCell amount="8.000" strike="10.000" />);

    expect(container.querySelector("s")).toHaveTextContent(
      "Regular price: 10.000"
    );
  });

  it("shows a muted dash without an amount and aligns left in a card", () => {
    const { unmount } = render(<MoneyCell amount={null} />);
    expect(screen.getByText("—")).toHaveClass("text-muted-foreground");
    unmount();

    const { container } = inCard(<MoneyCell amount="1.000" currency="SAR" />);
    expect(container.textContent).toContain("1.000 SAR");
    expect(container.firstElementChild).toHaveClass("items-start");
  });
});

describe("ProgressCell", () => {
  it("shows value / max with a labelled bar", () => {
    render(
      <ProgressCell label="Credits used" max={50} tone="info" value={36} />
    );

    expect(screen.getByText("36 / 50")).toBeInTheDocument();
    const bar = screen.getByRole("progressbar", { name: "Credits used" });
    expect(bar).toHaveAttribute("aria-valuenow", "36");
    expect(bar).toHaveAttribute("aria-valuemax", "50");
  });

  it("uses a custom value label", () => {
    render(
      <ProgressCell label="x" max={10} value={3} valueLabel="3 of 10 used" />
    );

    expect(screen.getByText("3 of 10 used")).toBeInTheDocument();
  });

  it.each([null, 0])(
    "shows the bare value and no bar when max is %s",
    (max) => {
      render(<ProgressCell label="x" max={max} value={7} />);

      expect(screen.getByText("7")).toBeInTheDocument();
      expect(screen.queryByRole("progressbar")).toBeNull();
    }
  );

  it("drops the bar in a card", () => {
    inCard(<ProgressCell label="x" max={10} value={3} />);

    expect(screen.getByText("3 / 10")).toBeInTheDocument();
    expect(screen.queryByRole("progressbar")).toBeNull();
  });
});

describe("DateTimeCell", () => {
  it("shows the date, the time under it, a <time> and a full tooltip", () => {
    const { container } = render(<DateTimeCell value="2026-09-07T12:00:00Z" />);

    const time = container.querySelector("time");
    expect(time).toHaveAttribute("datetime", "2026-09-07T12:00:00Z");
    expect(time?.getAttribute("title")).toMatch(
      /^07 Sep 2026 \d\d:\d\d [AP]M/u
    );
    expect(screen.getByText("07 Sep 2026")).toHaveClass("font-medium");
    expect(time?.children).toHaveLength(2);
  });

  it("shows only the date in date mode", () => {
    const { container } = render(
      <DateTimeCell mode="date" value="2026-09-07" />
    );

    expect(container.querySelector("time")?.children).toHaveLength(1);
    expect(screen.getByText("07 Sep 2026")).toBeInTheDocument();
  });

  it("lets a relative caption replace the time", () => {
    render(<DateTimeCell relative="12 days left" value="2026-09-07" />);

    expect(screen.getByText("12 days left")).toBeInTheDocument();
  });

  it("shows a muted empty label with no <time>", () => {
    const { container } = render(
      <DateTimeCell emptyLabel="Never" value={null} />
    );

    expect(screen.getByText("Never")).toHaveClass("text-muted-foreground");
    expect(container.querySelector("time")).toBeNull();
  });
});
