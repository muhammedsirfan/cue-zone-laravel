import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { DataTableToolbar } from "@/components/vendor/data-table/data-table-toolbar";
import { DataTableViewOptions } from "@/components/vendor/data-table/data-table-view-options";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumnDef } from "@/lib/table-features";

const viewport = vi.hoisted(() => ({ phone: true }));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => viewport.phone }));

vi.mock("@inertiajs/react", () => ({
  router: {
    on: () => () => undefined,
    reload: vi.fn(),
  },
  usePage: () => ({ props: { datatable: { perPage: 10 } } }),
}));

type Person = { id: number; name: string };

const ROWS: Person[] = [
  { id: 1, name: "Ada" },
  { id: 2, name: "Grace" },
];

const columns: AppColumnDef<Person>[] = [
  { accessorKey: "name", header: "Name", id: "name" },
];

function Harness({
  activeFilterCount,
  rows = ROWS,
}: {
  activeFilterCount?: number;
  rows?: Person[];
}) {
  const { table } = useDataTable<Person>({
    columns,
    data: rows,
    getRowId: (row) => String(row.id),
    initialState: { pagination: { pageIndex: 0, pageSize: 10 } },
    pageCount: 1,
  });

  return (
    <DataTableToolbar
      activeFilterCount={activeFilterCount}
      propKey="users"
      table={table}
    >
      <DataTableViewOptions table={table} />
    </DataTableToolbar>
  );
}

function toolbar() {
  return screen.getByRole("toolbar");
}

function buttonNames() {
  return Array.from(toolbar().querySelectorAll("button")).map(
    (button) => button.getAttribute("aria-label") ?? button.textContent?.trim()
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  viewport.phone = true;
  window.innerWidth = 390;
});

describe("phone toolbar layout", () => {
  it("stacks a full-width search above one row of controls", () => {
    render(<Harness />);

    const search = screen.getByPlaceholderText("Search all columns...");
    const searchField = search.closest(
      '[data-slot="data-table-toolbar-search"]'
    );

    expect(searchField).toHaveClass("w-full");

    const actions = toolbar().querySelector(
      '[data-slot="data-table-toolbar-actions"]'
    );

    expect(actions).not.toBeNull();
    expect(actions).toHaveClass("flex-nowrap");
    expect(
      within(actions as HTMLElement).getByRole("button", { name: "Filters" })
    ).toHaveClass("flex-1");
  });

  it("renders View icon-only with its accessible name", () => {
    render(<Harness />);

    const view = screen.getByRole("combobox", { name: "Toggle columns" });

    expect(view).toBeVisible();
    expect(view).toHaveTextContent("");
    expect(within(view).queryByText("View")).not.toBeInTheDocument();
  });

  it("leaves the row container to own the alignment", () => {
    render(<Harness />);

    const view = screen.getByRole("combobox", { name: "Toggle columns" });

    expect(view).not.toHaveClass("ml-auto");
    expect(view.parentElement).toHaveClass("flex");
  });
});

describe("toolbar icons", () => {
  it("renders the Filters and View icons at size-4", () => {
    render(<Harness />);

    const filters = screen.getByRole("button", { name: "Filters" });
    const view = screen.getByRole("combobox", { name: "Toggle columns" });

    expect(filters.querySelector("svg")).toHaveClass("size-4");
    expect(view.querySelector("svg")).toHaveClass("size-4");
  });

  it("leaves icon-to-label spacing to the button gap", () => {
    render(<Harness />);

    const icons = toolbar().querySelectorAll("svg");

    expect(icons.length).toBeGreaterThan(0);
    for (const icon of icons) {
      expect(icon.getAttribute("class")).not.toMatch(/\b(?:mr|ml)-2\b/u);
    }
  });
});

describe("toolbar under a search that matches nothing", () => {
  it("renders the same buttons in the same order as with rows", async () => {
    const user = userEvent.setup();

    const { unmount } = render(<Harness rows={ROWS} />);
    await user.type(
      screen.getByPlaceholderText("Search all columns..."),
      "nothing"
    );
    const filled = buttonNames();
    unmount();

    render(<Harness rows={[]} />);
    await user.type(
      screen.getByPlaceholderText("Search all columns..."),
      "nothing"
    );

    expect(buttonNames()).toEqual(filled);
    expect(filled).toEqual([
      "Clear search",
      "Filters",
      "Refresh table",
      "Toggle columns",
    ]);
  });
});

describe("active filter count", () => {
  it("keeps the badge inside the Filters button, without negative offsets", () => {
    render(<Harness activeFilterCount={3} />);

    const filters = screen.getByRole("button", { name: /filters/iu });
    const badge = within(filters).getByText("3");

    expect(filters).toContainElement(badge);
    expect(badge).not.toHaveClass("absolute");
    expect(badge.className).not.toMatch(/-top-|-right-/u);
  });
});

describe("reset", () => {
  it.each([
    ["a phone", true, 390],
    ["a wide screen", false, 1280],
  ])(
    "has no Reset button in the toolbar on %s",
    async (_name, phone, width) => {
      viewport.phone = phone;
      window.innerWidth = width;
      const user = userEvent.setup();
      render(<Harness />);

      await user.type(
        screen.getByPlaceholderText("Search all columns..."),
        "ada"
      );

      expect(
        screen.queryByRole("button", { name: /reset filter/iu })
      ).not.toBeInTheDocument();
      expect(
        screen.getByRole("button", { name: "Remove filter Search: ada" })
      ).toBeInTheDocument();
    }
  );
});
