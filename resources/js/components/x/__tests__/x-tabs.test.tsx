import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import { XTabs, XTabsList, XTabsTrigger } from "../x-tabs";

function renderTabs(variant?: "line" | "pill") {
  render(
    <XTabs defaultValue="a" variant={variant}>
      <XTabsList>
        <XTabsTrigger value="a">API &amp; ERP</XTabsTrigger>
        <XTabsTrigger value="b">Ledger entries (0)</XTabsTrigger>
      </XTabsList>
    </XTabs>
  );
}

describe("XTabs", () => {
  it("renders the line variant by default, scrolling instead of wrapping", () => {
    renderTabs();

    const list = screen.getByRole("tablist");

    expect(list).toHaveAttribute("data-variant", "line");
    expect(list.parentElement?.className).toContain("overflow-x-auto");
    expect(screen.getByRole("tab", { name: "API & ERP" }).className).toContain(
      "whitespace-nowrap"
    );
  });

  it("renders the pill variant on the default list style", () => {
    renderTabs("pill");

    expect(screen.getByRole("tablist")).toHaveAttribute(
      "data-variant",
      "default"
    );
  });
});
