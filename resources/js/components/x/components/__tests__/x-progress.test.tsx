import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { XProgress } from "../x-progress";

describe("XProgress", () => {
  it("reports value, max and label as a progressbar", () => {
    render(<XProgress label="Credits used" max={10} value={4} />);

    const bar = screen.getByRole("progressbar", { name: "Credits used" });
    expect(bar).toHaveAttribute("aria-valuenow", "4");
    expect(bar).toHaveAttribute("aria-valuemin", "0");
    expect(bar).toHaveAttribute("aria-valuemax", "10");
    expect((bar.firstChild as HTMLElement).style.width).toBe("40%");
  });

  it.each([0, -5, Number.NaN])("renders nothing when max is %s", (max) => {
    const { container } = render(<XProgress label="x" max={max} value={3} />);

    expect(container).toBeEmptyDOMElement();
  });

  it("clamps a value above max to a full bar", () => {
    render(<XProgress label="x" max={10} value={25} />);

    const bar = screen.getByRole("progressbar");
    expect(bar).toHaveAttribute("aria-valuenow", "10");
    expect((bar.firstChild as HTMLElement).style.width).toBe("100%");
  });

  it("clamps a negative value to an empty bar", () => {
    render(<XProgress label="x" max={10} value={-3} />);

    const bar = screen.getByRole("progressbar");
    expect(bar).toHaveAttribute("aria-valuenow", "0");
    expect((bar.firstChild as HTMLElement).style.width).toBe("0%");
  });

  it("uses the tone's fill class", () => {
    render(<XProgress label="x" max={10} tone="danger" value={5} />);

    expect(screen.getByRole("progressbar").firstChild).toHaveClass(
      "bg-destructive"
    );
  });
});
