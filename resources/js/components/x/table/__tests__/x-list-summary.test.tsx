import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import type { ListSummaryFigure } from "../x-list-summary";

vi.mock("@inertiajs/react", () => ({
  Link: ({ children, href }: { children?: React.ReactNode; href: string }) => (
    <a href={href}>{children}</a>
  ),
}));

vi.mock("@/lib/i18n", () => ({
  useT: () => (key: string, replace?: Record<string, string | number>) => {
    if (key.startsWith("ui.time.")) {
      return `:count ${key}`;
    }

    return replace ? `${key} ${Object.values(replace).join(" ")}` : key;
  },
}));

const { XListSummary } = await import("../x-list-summary");

const figures: ListSummaryFigure[] = [
  { key: "in_view", kind: "count", label: "In view", of: null, value: 37 },
  { key: "breached", kind: "count", label: "Breached", of: 30, value: 4 },
];

describe("XListSummary", () => {
  it("renders each figure with its denominator and no icons", () => {
    const { container } = render(<XListSummary figures={figures} />);

    expect(screen.getByText("In view")).toBeInTheDocument();
    expect(screen.getByText("37")).toBeInTheDocument();
    expect(screen.getByText("4")).toBeInTheDocument();
    expect(screen.getByText("ui.list_summary.of 30")).toBeInTheDocument();
    expect(container.querySelector("svg")).toBeNull();
  });

  it("shows how long ago a moment figure was", () => {
    render(
      <XListSummary
        figures={[
          {
            key: "oldest",
            kind: "moment",
            label: "Oldest",
            of: null,
            value: new Date(Date.now() - 3 * 86_400_000).toISOString(),
          },
        ]}
      />
    );

    expect(screen.getByText("3 ui.time.days_ago")).toBeInTheDocument();
  });

  it("shows a money figure as the server sent it", () => {
    render(
      <XListSummary
        figures={[
          {
            key: "collected",
            kind: "money",
            label: "Collected",
            of: null,
            value: "14.750",
          },
        ]}
      />
    );

    expect(
      screen.getByText("ui.list_summary.money 14.750")
    ).toBeInTheDocument();
  });

  it("groups the thousands of a money figure without rounding it", () => {
    render(
      <XListSummary
        figures={[
          {
            key: "a",
            kind: "money",
            label: "A",
            of: null,
            value: "3353.000",
          },
          {
            key: "b",
            kind: "money",
            label: "B",
            of: null,
            value: "1234567.890",
          },
        ]}
      />
    );

    expect(
      screen.getByText("ui.list_summary.money 3,353.000")
    ).toBeInTheDocument();
    expect(
      screen.getByText("ui.list_summary.money 1,234,567.890")
    ).toBeInTheDocument();
  });

  it("shows an average with one decimal and its denominator", () => {
    render(
      <XListSummary
        figures={[
          {
            key: "average",
            kind: "average",
            label: "Average",
            of: 12,
            of_hint: "ui.rated",
            value: 4,
          },
        ]}
      />
    );

    expect(screen.getByText("4.0")).toBeInTheDocument();
    expect(screen.getByText("ui.rated 12")).toBeInTheDocument();
  });

  it("shows a skeleton while the figures load", () => {
    const { container } = render(<XListSummary />);

    expect(container.querySelector('[data-slot="skeleton"]')).not.toBeNull();
  });

  it("renders nothing for an empty view", () => {
    const { container } = render(<XListSummary figures={[]} />);

    expect(container).toBeEmptyDOMElement();
  });
});
