import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { StatusBadge, type StatusTone } from "../status-badge";

const TONE_CASES: [StatusTone, string][] = [
  ["success", "bg-success/12"],
  ["warning", "bg-warning/12"],
  ["info", "bg-info/12"],
  ["danger", "bg-destructive/10"],
  ["neutral", "bg-secondary"],
  ["brand", "bg-primary"],
];

describe("StatusBadge", () => {
  it.each(TONE_CASES)("renders the %s tone", (tone, className) => {
    render(<StatusBadge tone={tone}>Order placed</StatusBadge>);

    expect(screen.getByText("Order placed").className).toContain(className);
  });

  it("renders the tone's children", () => {
    render(<StatusBadge tone="danger">Payment failed</StatusBadge>);

    expect(screen.getByText("Payment failed")).toBeVisible();
  });
});
