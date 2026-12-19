import { act, render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const inertia = vi.hoisted(() => ({
  observers: [] as { callback: IntersectionObserverCallback; root: unknown }[],
  reload: vi.fn(),
  scrollProps: {} as Record<string, unknown>,
}));

vi.mock("@inertiajs/react", () => ({
  router: { on: () => () => undefined, reload: inertia.reload },
  usePage: () => ({
    props: {
      translations: {
        ui: {
          activity: {
            label: "Activity",
            load_more: "Load more",
            showing: "Showing :shown of :total",
          },
        },
      },
    },
    scrollProps: inertia.scrollProps,
  }),
}));

vi.stubGlobal(
  "IntersectionObserver",
  class {
    constructor(
      callback: IntersectionObserverCallback,
      options?: IntersectionObserverInit
    ) {
      inertia.observers.push({ callback, root: options?.root });
    }
    disconnect() {
      // no-op
    }
    observe() {
      // no-op
    }
  }
);

const { XActivityTimeline } = await import("../x-activity-timeline");

const rows = (count: number) =>
  Array.from({ length: count }, (_, index) => ({
    at: "2026-09-07T10:00:00Z",
    id: index + 1,
    label: `Event ${index + 1}`,
  }));

const page = (nextPage: number | null, currentPage: number) => ({
  activity: { currentPage, nextPage, pageName: "activity_page" },
});

beforeEach(() => {
  inertia.reload.mockReset();
  inertia.observers.length = 0;
});

const scrollFooterIntoView = (isIntersecting = true) => {
  const { callback } = inertia.observers.at(
    -1
  ) as (typeof inertia.observers)[0];

  act(() =>
    callback(
      [{ isIntersecting } as IntersectionObserverEntry],
      {} as IntersectionObserver
    )
  );
};

describe("XActivityTimeline paging", () => {
  it("shows the rows it holds, how many of the total, and a Load more button", () => {
    inertia.scrollProps = page(2, 1);
    render(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    expect(screen.getAllByRole("listitem")).toHaveLength(10);
    expect(screen.getByText("Showing 10 of 23")).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Load more" })
    ).toBeInTheDocument();
  });

  it("asks the server for the next page of that list only, keeping the url", async () => {
    inertia.scrollProps = page(2, 1);
    render(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    await userEvent.click(screen.getByRole("button", { name: "Load more" }));

    expect(inertia.reload).toHaveBeenCalledWith(
      expect.objectContaining({
        data: { activity_page: 2 },
        only: ["activity"],
        preserveUrl: true,
      })
    );
  });

  it("disables the button while the next page is loading and frees it when done", async () => {
    inertia.scrollProps = page(2, 1);
    render(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    await userEvent.click(screen.getByRole("button", { name: "Load more" }));

    const button = screen.getByRole("button", { name: "Load more" });

    expect(button).toBeDisabled();
    expect(button).toHaveAttribute("aria-busy", "true");

    const { onFinish } = inertia.reload.mock.calls[0][0] as {
      onFinish: () => void;
    };
    await vi.waitFor(() => {
      onFinish();
      expect(screen.getByRole("button", { name: "Load more" })).toBeEnabled();
    });
  });

  it("drops the button once every row is shown and keeps the count", () => {
    inertia.scrollProps = page(null, 3);
    render(
      <XActivityTimeline
        items={rows(23)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    expect(screen.getByText("Showing 23 of 23")).toBeInTheDocument();
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("adds no footer to a list that fits on one page", () => {
    inertia.scrollProps = page(null, 1);
    render(
      <XActivityTimeline
        items={rows(4)}
        paged={{ prop: "activity", total: 4 }}
      />
    );

    expect(screen.queryByText(/Showing/u)).toBeNull();
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("keeps a paged list in a scroll box, with the footer and its button inside", () => {
    inertia.scrollProps = page(2, 1);
    const { container } = render(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    const box = container.querySelector("[data-slot=x-scroll-box]");

    expect(box).toHaveClass("overflow-y-auto");
    expect(box).toBe(screen.getByRole("region", { name: "Activity" }));
    expect(box).toHaveAttribute("tabindex", "0");
    expect(box).toContainElement(
      screen.getByRole("button", { name: "Load more" })
    );
  });

  it("loads the next page, once, when the footer scrolls into the box", () => {
    inertia.scrollProps = page(2, 1);
    const { container } = render(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    expect(inertia.observers.at(-1)?.root).toBe(
      container.querySelector("[data-slot=x-scroll-box]")
    );

    scrollFooterIntoView(false);
    expect(inertia.reload).not.toHaveBeenCalled();

    scrollFooterIntoView();
    scrollFooterIntoView();

    expect(inertia.reload).toHaveBeenCalledTimes(1);
    expect(inertia.reload).toHaveBeenCalledWith(
      expect.objectContaining({
        data: { activity_page: 2 },
        only: ["activity"],
      })
    );
  });

  it("does not observe once every row is shown", () => {
    inertia.scrollProps = page(null, 3);
    render(
      <XActivityTimeline
        items={rows(23)}
        paged={{ prop: "activity", total: 23 }}
      />
    );

    expect(inertia.observers).toHaveLength(0);
  });

  it("goes back to the top when a reset leaves fewer rows, before it observes again", () => {
    inertia.scrollProps = page(3, 2);
    const { container, rerender } = render(
      <XActivityTimeline
        items={rows(20)}
        paged={{ prop: "activity", total: 35 }}
      />
    );
    const box = container.querySelector(
      "[data-slot=x-scroll-box]"
    ) as HTMLElement;
    const scrollTo = vi.fn();
    box.scrollTo = scrollTo;

    inertia.scrollProps = page(2, 1);
    rerender(
      <XActivityTimeline
        items={rows(10)}
        paged={{ prop: "activity", total: 35 }}
      />
    );

    expect(scrollTo).toHaveBeenCalledWith({ top: 0 });

    scrollTo.mockClear();
    rerender(
      <XActivityTimeline
        items={rows(20)}
        paged={{ prop: "activity", total: 35 }}
      />
    );

    expect(scrollTo).not.toHaveBeenCalled();
  });
});
