import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", () => ({
  Link: ({ href, children }: { href: string; children: React.ReactNode }) => (
    <a href={href}>{children}</a>
  ),
}));

const { XMetricStrip } = await import("../x-metric-strip");

describe("XMetricStrip", () => {
  it("drops items without a value but keeps zero", () => {
    render(
      <XMetricStrip
        items={[
          { label: "Quoted", value: "BHD 12.000" },
          { label: "Paid", value: null },
          { label: "Open", value: 0 },
        ]}
      />
    );

    expect(screen.getByText("Quoted")).toBeInTheDocument();
    expect(screen.getByText("Open")).toBeInTheDocument();
    expect(screen.queryByText("Paid")).toBeNull();
  });

  it("renders nothing when every item is empty", () => {
    const { container } = render(
      <XMetricStrip items={[{ label: "Paid", value: undefined }]} />
    );

    expect(container).toBeEmptyDOMElement();
  });

  it("renders a named progressbar and a link", () => {
    render(
      <XMetricStrip
        items={[
          {
            href: "/admin/tickets/1",
            label: "Balance",
            progress: { max: 100, value: 25 },
            value: "BHD 75.000",
          },
        ]}
      />
    );

    expect(
      screen.getByRole("progressbar", { name: "Balance" })
    ).toHaveAttribute("aria-valuenow", "25");
    expect(screen.getByRole("link")).toHaveAttribute(
      "href",
      "/admin/tickets/1"
    );
  });

  it("keeps the hint under the value at every width when stacked", () => {
    const items = [{ hint: "of 12 active", label: "Engineers", value: "7" }];
    const { rerender } = render(<XMetricStrip items={items} />);

    expect(screen.getByText("7").parentElement?.className).toContain(
      "md:flex-row"
    );

    rerender(<XMetricStrip items={items} stacked />);

    expect(screen.getByText("7").parentElement?.className).not.toContain(
      "md:flex-row"
    );
  });
});
