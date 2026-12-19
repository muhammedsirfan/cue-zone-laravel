import type { ColumnFiltersState, Updater } from "@tanstack/react-table";
import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { DataTableFacetedFilter } from "@/components/vendor/data-table/data-table-faceted-filter";
import { DataTableToolbar } from "@/components/vendor/data-table/data-table-toolbar";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumnDef } from "@/lib/table-features";

const viewport = vi.hoisted(() => ({ phone: true }));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => viewport.phone }));

vi.mock("@inertiajs/react", () => ({
  router: { get: vi.fn(), on: () => () => undefined, reload: vi.fn() },
  usePage: () => ({
    component: "products/index",
    props: { datatable: { perPage: 10, perPageOptions: [10, 25] } },
    url: "/products",
    version: "v1",
  }),
}));

type Row = { id: number };

const OPTIONS = [
  { label: "Active", value: "1" },
  { label: "Inactive", value: "0" },
];

const columns: AppColumnDef<Row>[] = [
  {
    accessorKey: "status",
    id: "status",
    meta: { label: "Status", options: OPTIONS, variant: "multiSelect" },
  },
  {
    accessorKey: "category",
    id: "category",
    meta: {
      label: "Category",
      options: [
        { label: "Lamps", value: "lamps" },
        { label: "Chairs", value: "chairs" },
      ],
      variant: "multiSelect",
    },
  },
  { accessorKey: "name", id: "name", meta: { label: "Name", variant: "text" } },
];

const onFilterChange = vi.fn<(updater: Updater<ColumnFiltersState>) => void>();
const fetchMock = vi.fn();

function Harness({
  columnFilters = [],
}: {
  columnFilters?: ColumnFiltersState;
}) {
  const { table } = useDataTable<Row>({
    columns,
    data: [],
    getRowId: (row) => String(row.id),
    initialState: {
      columnFilters,
      pagination: { pageIndex: 0, pageSize: 10 },
    },
    onFilterChange,
    pageCount: 1,
  });

  return (
    <DataTableToolbar propKey="products" routeUrl="/products" table={table} />
  );
}

function applied(): ColumnFiltersState {
  const [updater] = onFilterChange.mock.calls[0];

  return typeof updater === "function" ? updater([]) : updater;
}

function sheet() {
  return screen.getByRole("dialog", { name: "Filters" });
}

function applyButton() {
  return within(sheet()).getByRole("button", {
    name: /^(apply|show \d+ results)/iu,
  });
}

beforeEach(() => {
  vi.clearAllMocks();
  viewport.phone = true;
  window.innerWidth = 390;
  fetchMock.mockRejectedValue(new TypeError("offline"));
  vi.stubGlobal("fetch", fetchMock);
});

describe("filter sheet on phones", () => {
  it("opens a bottom sheet instead of the inline panel", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));

    expect(sheet()).toHaveAttribute("data-side", "bottom");
    expect(
      document.querySelector('[data-slot="data-table-toolbar-filters"]')
    ).toBeNull();
    expect(within(sheet()).getByText("Status")).toBeInTheDocument();
    expect(within(sheet()).getByText("Category")).toBeInTheDocument();
    expect(within(sheet()).getByLabelText("Name")).toBeInTheDocument();
  });

  it("toggles the inline panel on desktop", async () => {
    viewport.phone = false;
    window.innerWidth = 1280;
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();
    expect(
      document.querySelector('[data-slot="data-table-toolbar-filters"]')
    ).not.toBeNull();
  });

  it("does not visit when a filter changes in the sheet", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(within(sheet()).getByRole("checkbox", { name: "Active" }));

    expect(
      within(sheet()).getByRole("checkbox", { name: "Active" })
    ).toBeChecked();
    expect(onFilterChange).not.toHaveBeenCalled();
  });

  it("issues exactly one visit with every draft filter on Apply", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(within(sheet()).getByRole("checkbox", { name: "Active" }));
    await user.click(within(sheet()).getByRole("checkbox", { name: "Lamps" }));
    await user.type(within(sheet()).getByLabelText("Name"), "ab");
    await user.click(applyButton());

    expect(onFilterChange).toHaveBeenCalledTimes(1);
    expect(applied()).toEqual([
      { id: "status", value: ["1"] },
      { id: "category", value: ["lamps"] },
      { id: "name", value: "ab" },
    ]);
    await waitFor(() =>
      expect(screen.queryByRole("dialog")).not.toBeInTheDocument()
    );
  });

  it("does not visit on Apply when nothing changed", async () => {
    const user = userEvent.setup();
    render(<Harness columnFilters={[{ id: "status", value: ["1"] }]} />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(applyButton());

    expect(onFilterChange).not.toHaveBeenCalled();
  });

  it("discards the draft when the sheet closes", async () => {
    const user = userEvent.setup();
    render(<Harness columnFilters={[{ id: "status", value: ["1"] }]} />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(
      within(sheet()).getByRole("checkbox", { name: "Inactive" })
    );
    await user.keyboard("{Escape}");
    await waitFor(() =>
      expect(screen.queryByRole("dialog")).not.toBeInTheDocument()
    );
    await user.click(screen.getByRole("button", { name: /filters/iu }));

    expect(
      within(sheet()).getByRole("checkbox", { name: "Active" })
    ).toBeChecked();
    expect(
      within(sheet()).getByRole("checkbox", { name: "Inactive" })
    ).not.toBeChecked();
    expect(onFilterChange).not.toHaveBeenCalled();
  });

  it("Reset clears the draft, and the URL only once Apply runs", async () => {
    const user = userEvent.setup();
    render(<Harness columnFilters={[{ id: "status", value: ["1"] }]} />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(within(sheet()).getByRole("button", { name: "Reset" }));

    expect(
      within(sheet()).getByRole("checkbox", { name: "Active" })
    ).not.toBeChecked();
    expect(onFilterChange).not.toHaveBeenCalled();

    await user.click(applyButton());

    expect(onFilterChange).toHaveBeenCalledTimes(1);
    expect(applied()).toEqual([]);
  });

  it("shows the result count once the preview settles", async () => {
    fetchMock.mockResolvedValue({
      json: async () => ({ props: { products: { meta: { total: 3 } } } }),
      ok: true,
      status: 200,
    });
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(within(sheet()).getByRole("checkbox", { name: "Active" }));

    expect(
      await within(sheet()).findByRole("button", { name: "Show 3 results" })
    ).toBeInTheDocument();
  });

  it("falls back to a plain Apply when the count request fails", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("button", { name: /filters/iu }));
    await user.click(within(sheet()).getByRole("checkbox", { name: "Active" }));
    await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(1));

    expect(
      await within(sheet()).findByRole("button", { name: "Apply" })
    ).toBeEnabled();
  });

  it("returns focus to the Filters button when the sheet closes", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    const trigger = screen.getByRole("button", { name: /filters/iu });
    await user.click(trigger);
    await user.keyboard("{Escape}");

    await waitFor(() => expect(trigger).toHaveFocus());
  });
});

describe("stacked faceted filter", () => {
  it("renders checkbox rows with accessible names and reports changes", async () => {
    const onChange = vi.fn();
    const user = userEvent.setup();
    const Wrapper = () => {
      const { table } = useDataTable<Row>({
        columns,
        data: [],
        getRowId: (row) => String(row.id),
        pageCount: 1,
      });

      return (
        <DataTableFacetedFilter
          column={table.getColumn("status")}
          layout="stacked"
          multiple
          onChange={onChange}
          options={OPTIONS}
          title="Status"
          value={["0"]}
        />
      );
    };
    render(<Wrapper />);

    expect(screen.getByRole("checkbox", { name: "Active" })).not.toBeChecked();
    expect(screen.getByRole("checkbox", { name: "Inactive" })).toBeChecked();

    await user.click(screen.getByRole("checkbox", { name: "Active" }));

    expect(onChange).toHaveBeenCalledWith(["0", "1"]);
  });
});
