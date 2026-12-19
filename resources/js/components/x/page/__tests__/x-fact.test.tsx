import { render, screen } from "@testing-library/react";
import { Phone } from "lucide-react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", () => ({
  Link: ({
    href,
    children,
    ...rest
  }: {
    href: string;
    children: React.ReactNode;
  }) => (
    <a data-inertia="" href={href} {...rest}>
      {children}
    </a>
  ),
  router: { on: () => () => undefined },
  usePage: () => ({
    props: {
      translations: {
        ui: { records: { not_verified: "Not verified", verified: "Verified" } },
      },
    },
  }),
}));

const { XFact, XFactGrid, XFactList } = await import("../x-fact");

describe("XFact", () => {
  it.each([null, undefined, ""])("renders nothing for %j", (value) => {
    const { container } = render(
      <XFact icon={Phone} label="Phone" value={value} />
    );

    expect(container).toBeEmptyDOMElement();
  });

  it("draws no icon when none is given", () => {
    const { container } = render(<XFact label="Phone" value="123" />);

    expect(container.querySelector("svg")).toBeNull();
    expect(screen.getByText("123")).toBeInTheDocument();
  });

  it("keeps an empty value when hideWhenEmpty is off", () => {
    render(<XFact hideWhenEmpty={false} icon={Phone} label="Phone" value="" />);

    expect(screen.getByText("Phone:")).toBeInTheDocument();
  });

  it("names the fact for screen readers and a tooltip when the label is hidden", () => {
    const { container } = render(
      <XFact icon={Phone} label="Phone" value="+973 3000 0000" />
    );

    expect(screen.getByText("Phone:", { exact: false })).toHaveClass("sr-only");
    expect(container.firstChild).toHaveAttribute("title", "Phone");
  });

  it("shows the label as a caption in a grid", () => {
    render(
      <XFactGrid>
        <XFact icon={Phone} label="Phone" value="123" />
      </XFactGrid>
    );

    expect(screen.getByText("Phone")).not.toHaveClass("sr-only");
  });

  it("uses an anchor for tel:, mailto: and a new-tab anchor for http", () => {
    render(
      <XFactList>
        <XFact
          href="tel:+97330000000"
          icon={Phone}
          label="Phone"
          value="call"
        />
        <XFact href="mailto:a@b.c" icon={Phone} label="Email" value="mail" />
        <XFact
          href="https://example.com"
          icon={Phone}
          label="Web"
          value="web"
        />
      </XFactList>
    );

    expect(screen.getByRole("link", { name: "call" })).not.toHaveAttribute(
      "data-inertia"
    );
    expect(screen.getByRole("link", { name: "mail" })).toHaveAttribute(
      "href",
      "mailto:a@b.c"
    );
    expect(screen.getByRole("link", { name: "web" })).toHaveAttribute(
      "rel",
      "noopener noreferrer"
    );
  });

  it("uses an Inertia link for an internal path", () => {
    render(
      <XFact href="/admin/customers/1" icon={Phone} label="C" value="Sara" />
    );

    expect(screen.getByRole("link", { name: "Sara" })).toHaveAttribute(
      "data-inertia"
    );
  });

  it("announces verification state, and nothing when unknown", () => {
    const { rerender } = render(
      <XFact icon={Phone} label="Phone" value="1" verified />
    );

    expect(screen.getByText("Verified")).toHaveClass("sr-only");

    rerender(<XFact icon={Phone} label="Phone" value="1" verified={false} />);
    expect(screen.getByText("Not verified")).toBeInTheDocument();

    rerender(<XFact icon={Phone} label="Phone" value="1" verified={null} />);
    expect(screen.queryByText(/verified/iu)).toBeNull();
  });
});
