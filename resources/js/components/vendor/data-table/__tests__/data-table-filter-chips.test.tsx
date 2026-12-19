import type { ColumnFiltersState } from "@tanstack/react-table";
import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import {
  DataTableFilterChips,
  formatFilterChip,
} from "@/components/vendor/data-table/data-table-filter-chips";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumn, AppColumnDef } from "@/lib/table-features";

vi.mock("@inertiajs/react", () => ({
  router: { on: () => () => undefined, reload: vi.fn() },
  usePage: () => ({ props: { datatable: { perPage: 10 } } }),
}));

type Row = { id: number };

const columns: AppColumnDef<Row>[] = [
  {
    accessorKey: "status",
    id: "status",
    meta: {
      label: "Status",
      options: [
        { label: "Active", value: "1" },
        { label: "Inactive", value: "0" },
      ],
      variant: "multiSelect",
    },
  },
  {
    accessorKey: "category",
    id: "category",
    meta: {
      label: "Category",
      options: [
        { label: "Lamps", value: "lamps" },
        { label: "Chairs", value: "chairs" },
        { label: "Desks", value: "desks" },
      ],
      variant: "multiSelect",
    },
  },
  {
    accessorKey: "price",
    id: "price",
    meta: { label: "Price", unit: "USD", variant: "range" },
  },
  {
    accessorKey: "created_at",
    id: "created_at",
    meta: { label: "Created", variant: "dateRange" },
  },
  { accessorKey: "name", id: "name", meta: { label: "Name", variant: "text" } },
];

function Harness({
  columnFilters = [],
  globalFilter = "",
  onFilterChange,
  onGlobalFilterChange,
}: {
  columnFilters?: ColumnFiltersState;
  globalFilter?: string;
  onFilterChange?: (updater: unknown) => void;
  onGlobalFilterChange?: (updater: unknown) => void;
}) {
  const { table } = useDataTable<Row>({
    columns,
    data: [],
    getRowId: (row) => String(row.id),
    initialState: {
      columnFilters,
      globalFilter,
      pagination: { pageIndex: 0, pageSize: 10 },
    },
    onFilterChange,
    onGlobalFilterChange,
    pageCount: 1,
  });

  return <DataTableFilterChips table={table} />;
}

function chips() {
  return screen.getByRole("group", { name: "Active filters" });
}

beforeEach(() => {
  vi.clearAllMocks();
});

describe("formatFilterChip", () => {
  const column = (id: string) => ({
    columnDef: columns.find((def) => def.id === id),
    id,
  });
  const format = (id: string, value: unknown) =>
    formatFilterChip(column(id) as unknown as AppColumn<Row>, value);

  it("maps multiSelect values to option labels and collapses past two as +N", () => {
    expect(format("status", ["1"])).toBe("Active");
    expect(format("status", ["1", "0"])).toBe("Active, Inactive");
    expect(format("category", ["lamps", "chairs", "desks"])).toBe(
      "Lamps, Chairs +1"
    );
  });

  it("falls back to the raw value for an unknown option", () => {
    expect(format("status", ["9"])).toBe("9");
  });

  it("formats a range with its unit", () => {
    expect(format("price", [10, 50])).toBe("10–50 USD");
  });

  it("formats a dateRange through formatDate", () => {
    expect(format("created_at", ["2026-09-07", "2026-09-09"])).toBe(
      "07 Sep 2026 – 09 Sep 2026"
    );
    expect(format("created_at", ["2026-09-07", ""])).toBe("From 07 Sep 2026");
  });

  it("shows text values as typed", () => {
    expect(format("name", "lamp")).toBe("lamp");
  });
});

describe("DataTableFilterChips", () => {
  it("renders one chip per active column filter and one for search", () => {
    render(
      <Harness
        columnFilters={[
          { id: "status", value: ["1"] },
          { id: "name", value: "ada" },
        ]}
        globalFilter="lamp"
      />
    );

    expect(within(chips()).getByText("Status: Active")).toBeVisible();
    expect(within(chips()).getByText("Name: ada")).toBeVisible();
    expect(within(chips()).getByText("Search: lamp")).toBeVisible();
  });

  it("renders nothing with no active filters", () => {
    const { container } = render(
      <Harness columnFilters={[{ id: "status", value: [] }]} />
    );

    expect(container).toBeEmptyDOMElement();
  });

  it('names the remove button "Remove filter Status: Active"', () => {
    render(<Harness columnFilters={[{ id: "status", value: ["1"] }]} />);

    expect(
      screen.getByRole("button", { name: "Remove filter Status: Active" })
    ).toBeVisible();
  });

  it("removing a chip clears only that column", async () => {
    const user = userEvent.setup();
    const onFilterChange = vi.fn();
    render(
      <Harness
        columnFilters={[
          { id: "status", value: ["1"] },
          { id: "name", value: "ada" },
        ]}
        onFilterChange={onFilterChange}
      />
    );

    await user.click(
      screen.getByRole("button", { name: "Remove filter Status: Active" })
    );

    const updater = onFilterChange.mock.calls[0][0] as (
      old: ColumnFiltersState
    ) => ColumnFiltersState;

    expect(
      updater([
        { id: "status", value: ["1"] },
        { id: "name", value: "ada" },
      ])
    ).toEqual([{ id: "name", value: "ada" }]);
    expect(screen.queryByText("Status: Active")).not.toBeInTheDocument();
    expect(screen.getByText("Name: ada")).toBeVisible();
  });

  it("removing the search chip clears the search only", async () => {
    const user = userEvent.setup();
    const onGlobalFilterChange = vi.fn();
    render(
      <Harness
        columnFilters={[{ id: "status", value: ["1"] }]}
        globalFilter="lamp"
        onGlobalFilterChange={onGlobalFilterChange}
      />
    );

    await user.click(
      screen.getByRole("button", { name: "Remove filter Search: lamp" })
    );

    expect(onGlobalFilterChange).toHaveBeenCalledTimes(1);
    expect(screen.queryByText("Search: lamp")).not.toBeInTheDocument();
    expect(screen.getByText("Status: Active")).toBeVisible();
  });

  it("shows Clear all only with two or more chips, and it resets filters and search", async () => {
    const user = userEvent.setup();
    const { unmount } = render(
      <Harness columnFilters={[{ id: "status", value: ["1"] }]} />
    );

    expect(
      screen.queryByRole("button", { name: "Clear all" })
    ).not.toBeInTheDocument();
    unmount();

    render(
      <Harness
        columnFilters={[{ id: "status", value: ["1"] }]}
        globalFilter="lamp"
      />
    );

    await user.click(screen.getByRole("button", { name: "Clear all" }));

    expect(screen.queryByRole("group")).not.toBeInTheDocument();
  });
});
