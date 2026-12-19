import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { XRecordSection } from "../x-record-section";

describe("XRecordSection", () => {
  it("renders title, count, action and content", () => {
    render(
      <XRecordSection
        action={<button type="button">Add</button>}
        count={0}
        title="Notes"
      >
        Body
      </XRecordSection>
    );

    expect(screen.getByRole("heading", { name: "Notes" })).toBeInTheDocument();
    expect(screen.getByText("0")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Add" })).toBeInTheDocument();
    expect(screen.getByText("Body")).toBeVisible();
  });

  it("toggles aria-expanded and hides the content when collapsible", () => {
    render(
      <XRecordSection collapsible title="Devices">
        Body
      </XRecordSection>
    );

    const toggle = screen.getByRole("button");

    expect(toggle).toHaveAttribute("aria-expanded", "true");

    fireEvent.click(toggle);

    expect(toggle).toHaveAttribute("aria-expanded", "false");
    expect(screen.getByText("Body")).not.toBeVisible();
  });

  it("starts closed with defaultOpen false", () => {
    render(
      <XRecordSection collapsible defaultOpen={false} title="Devices">
        Body
      </XRecordSection>
    );

    expect(screen.getByRole("button")).toHaveAttribute(
      "aria-expanded",
      "false"
    );
  });

  it("has no toggle when not collapsible", () => {
    render(<XRecordSection title="Notes">Body</XRecordSection>);

    expect(screen.queryByRole("button")).toBeNull();
  });
});
