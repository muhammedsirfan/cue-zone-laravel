import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { Tabs, TabsTrigger } from "@/components/shadcn/ui/tabs";
import { XScrollTabsList } from "../x-scroll-tabs-list";

describe("XScrollTabsList", () => {
  it("renders the tablist inside a horizontally scrolling, scrollbar-free wrapper", () => {
    render(
      <Tabs defaultValue="alpha">
        <XScrollTabsList>
          <TabsTrigger value="alpha">Alpha</TabsTrigger>
          <TabsTrigger value="beta">Beta</TabsTrigger>
        </XScrollTabsList>
      </Tabs>
    );

    const tablist = screen.getByRole("tablist");
    expect(tablist).toBeInTheDocument();
    expect(tablist.parentElement).toHaveClass(
      "overflow-x-auto",
      "overflow-y-hidden",
      "scrollbar-none"
    );
  });

  afterEach(() => {
    Reflect.deleteProperty(HTMLElement.prototype, "scrollTo");
  });

  it("scrolls the strip to the selected tab when it changes, never the page", async () => {
    const stripScroll = vi.fn();
    HTMLElement.prototype.scrollTo = stripScroll;
    const pageScroll = vi
      .spyOn(window, "scrollTo")
      .mockImplementation(() => undefined);

    render(
      <Tabs defaultValue="alpha">
        <XScrollTabsList>
          <TabsTrigger value="alpha">Alpha</TabsTrigger>
          <TabsTrigger value="beta">Beta</TabsTrigger>
        </XScrollTabsList>
      </Tabs>
    );
    stripScroll.mockClear();

    fireEvent.click(screen.getByRole("tab", { name: "Beta" }));

    await waitFor(() => expect(stripScroll).toHaveBeenCalled());
    expect(pageScroll).not.toHaveBeenCalled();
  });
});
