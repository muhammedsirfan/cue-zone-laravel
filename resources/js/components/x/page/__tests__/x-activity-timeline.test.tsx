import { render, screen, within } from "@testing-library/react";
import { Bell } from "lucide-react";
import { describe, expect, it } from "vitest";
import { XActivityTimeline } from "../x-activity-timeline";

const items = [
  { actor: "Sara", at: "2026-09-07T10:00:00Z", id: 1, label: "Created" },
  { at: "2026-09-07T12:00:00Z", detail: "Note", id: 2, label: "Assigned" },
  { at: "2026-09-08T09:00:00Z", id: 3, label: "Closed" },
];

describe("XActivityTimeline", () => {
  it("renders an ordered list with the actor", () => {
    render(<XActivityTimeline items={items} />);

    expect(screen.getAllByRole("listitem")).toHaveLength(3);
    expect(screen.getByText("Sara", { exact: false })).toBeInTheDocument();
    expect(screen.getByText("Note")).toBeInTheDocument();
  });

  it("draws a neutral dot without an icon, and the icon when given", () => {
    const { container } = render(
      <XActivityTimeline
        items={[
          { at: "2026-09-07T10:00:00Z", id: 1, label: "Plain" },
          { at: "2026-09-07T11:00:00Z", icon: Bell, id: 2, label: "Sent" },
        ]}
      />
    );

    expect(container.querySelectorAll("[data-slot=timeline-dot]")).toHaveLength(
      1
    );
    expect(container.querySelectorAll("svg")).toHaveLength(1);
  });

  it("groups by day under date headings", () => {
    render(<XActivityTimeline groupByDay items={items} />);

    const headings = screen.getAllByRole("heading");

    expect(headings).toHaveLength(2);
    expect(headings[0]).toHaveTextContent("07 Sep 2026");

    const firstDay = headings[0].closest("li") as HTMLElement;

    expect(within(firstDay).getByText("Created")).toBeInTheDocument();
    expect(within(firstDay).queryByText("Closed")).toBeNull();
  });

  it("shows the empty label, or nothing without one", () => {
    const { container, rerender } = render(
      <XActivityTimeline emptyLabel="No activity" items={[]} />
    );

    expect(screen.getByText("No activity")).toBeInTheDocument();

    rerender(<XActivityTimeline items={[]} />);
    expect(container).toBeEmptyDOMElement();
  });
});
