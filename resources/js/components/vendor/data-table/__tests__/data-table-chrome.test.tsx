import { render, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { type ComponentType, useState } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import { TooltipProvider } from "@/components/shadcn/ui/tooltip";
import { DataTable } from "@/components/vendor/data-table/data-table";
import {
  DataTableActionBar,
  DataTableActionBarAction,
} from "@/components/vendor/data-table/data-table-action-bar";
import { DataTableTabs } from "@/components/vendor/data-table/data-table-tabs";
import { DataTableViewOptions } from "@/components/vendor/data-table/data-table-view-options";
import { useDataTable } from "@/hooks/use-data-table";
import type { AppColumnDef } from "@/lib/table-features";

const viewport = vi.hoisted(() => ({ phone: true }));

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => viewport.phone }));

vi.mock("@inertiajs/react", () => ({
  Link: ({ children }: { children?: React.ReactNode }) => <>{children}</>,
  router: {
    delete: vi.fn(),
    get: vi.fn(),
    on: () => () => undefined,
    post: vi.fn(),
    prefetch: vi.fn(),
    reload: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users", "delete.users"] },
      datatable: { perPage: 10 },
    },
    url: "/admin/users",
  }),
}));

// Motion's shared `layoutId` identity lives in the browser's layout pass,
// which jsdom never runs. Render the id as an attribute so tests can tell two
// pills apart; every other prop passes through unchanged.
vi.mock("motion/react", async (importOriginal) => {
  const actual = await importOriginal<typeof import("motion/react")>();
  const { createElement } = await import("react");

  const cache = new Map<string, ComponentType>();

  const componentFor = (tag: string): ComponentType => {
    let component = cache.get(tag);
    if (!component) {
      component = ({ layoutId, ...rest }: Record<string, unknown>) =>
        createElement(tag, {
          ...rest,
          "data-layout-id": typeof layoutId === "string" ? layoutId : undefined,
        });
      cache.set(tag, component);
    }
    return component;
  };

  return {
    ...actual,
    motion: new Proxy(
      {},
      {
        get: (_, tag: string) => componentFor(tag),
      }
    ),
  };
});

type Person = { id: number; name: string };

const ROWS: Person[] = [{ id: 1, name: "Ada" }];

const columns: AppColumnDef<Person>[] = [
  {
    cell: ({ row }) => (
      <Checkbox
        aria-label="Select row"
        checked={row.getIsSelected()}
        onCheckedChange={(value) => row.toggleSelected(!!value)}
      />
    ),
    id: "select",
  },
  { accessorKey: "name", header: "Name", id: "name" },
];

function Harness() {
  const { table } = useDataTable<Person>({
    columns,
    data: ROWS,
    getRowId: (row) => String(row.id),
    initialState: { pagination: { pageIndex: 0, pageSize: 10 } },
    pageCount: 3,
  });

  return (
    <TooltipProvider>
      <DataTable
        actionBar={
          <DataTableActionBar table={table}>
            <DataTableActionBarAction>Delete</DataTableActionBarAction>
          </DataTableActionBar>
        }
        isSelectable
        table={table}
        totalCount={ROWS.length}
      />
    </TooltipProvider>
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  localStorage.clear();
  viewport.phone = true;
  window.innerWidth = 375;
});

describe("phone pagination", () => {
  it("shows previous, next and the page label, with rows-per-page in a menu", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    expect(
      screen.getByRole("button", { name: "Go to previous page" })
    ).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Go to next page" })
    ).toBeVisible();
    expect(screen.getByText("Page 1 of 3")).toBeVisible();
    expect(
      screen.queryByRole("button", { name: "Go to first page" })
    ).not.toBeInTheDocument();

    // Rows-per-page lives in the menu, not beside the arrows.
    expect(screen.queryByText("Items per page")).not.toBeInTheDocument();
    expect(screen.queryByRole("combobox")).not.toBeInTheDocument();

    await user.click(
      screen.getByRole("button", { name: "More pagination options" })
    );

    expect(
      await screen.findByRole("menuitem", { name: /first page/iu })
    ).toBeVisible();
    expect(screen.getByRole("menuitem", { name: /last page/iu })).toBeVisible();
    expect(screen.getByText("Items per page")).toBeVisible();
    expect(
      await screen.findByRole("menuitemradio", { name: "20" })
    ).toBeVisible();
  });

  it("centres the page label between exactly two arrows, without the p-1 inset", () => {
    render(<Harness />);

    const container = document.querySelector(
      '[data-slot="data-table-pagination"]'
    ) as HTMLElement;
    expect(container).not.toHaveClass("p-1");

    const prev = screen.getByRole("button", { name: "Go to previous page" });
    const next = screen.getByRole("button", { name: "Go to next page" });
    const row = prev.parentElement;
    expect(row).toBe(next.parentElement);

    const pageRow = within(row as HTMLElement);
    expect(pageRow.getAllByRole("button")).toHaveLength(2);

    const label = (row as HTMLElement).children[1] as HTMLElement;
    expect(label).toHaveTextContent("Page 1 of 3");
    expect(label).toHaveClass("flex-1", "text-center", "tabular-nums");
  });

  it("wraps a long selection summary instead of overflowing", async () => {
    const user = userEvent.setup();
    render(<Harness />);

    await user.click(screen.getByRole("checkbox", { name: "Select row" }));

    const selected = screen.getByText(/row\(s\) selected/u);
    expect(selected).not.toHaveClass("whitespace-nowrap");

    const summary = selected.parentElement as HTMLElement;
    expect(summary).not.toHaveClass("whitespace-nowrap");
    expect(summary).toHaveClass("flex-wrap");
  });

  it("keeps the desktop layout from lg up", () => {
    viewport.phone = false;
    window.innerWidth = 1280;
    render(<Harness />);

    expect(
      screen.getByRole("button", { name: "Go to first page" })
    ).toBeVisible();
    expect(
      screen.getByRole("button", { name: "Go to last page" })
    ).toBeVisible();
    expect(screen.getByText("Items per page")).toBeVisible();
    expect(screen.getByLabelText("Page number")).toBeVisible();
    expect(screen.getByRole("combobox")).toBeVisible();

    const container = document.querySelector(
      '[data-slot="data-table-pagination"]'
    ) as HTMLElement;
    expect(container).toHaveClass("p-1");
  });
});

const XDATA = {
  meta: {
    currentPage: 1,
    from: 1,
    lastPage: 1,
    perPage: 10,
    perPageOptions: [10],
    to: 1,
    total: 1,
  },
  rows: [{ name: "Ada", uuid: "u1" }],
  state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
};

async function renderXTable(
  props: Record<string, unknown> = { bulkDestroyUrl: "/admin/users/bulk" }
) {
  const { AbilityProvider } = await import("@/provider/ability");
  const { Entity } = await import("@/lib/permissions");
  const { XDataTable } = await import("@/components/x/table/x-data-table");

  return render(
    <AbilityProvider>
      <TooltipProvider>
        <XDataTable
          columns={[{ accessorKey: "name", header: "Name", id: "name" }]}
          data={XDATA as never}
          entity={Entity.Users}
          {...props}
        />
      </TooltipProvider>
    </AbilityProvider>
  );
}

async function findBulkBar() {
  return await waitFor(() => {
    const bar = screen
      .getAllByRole("toolbar")
      .find((node) => node.textContent?.includes("Selected"));
    expect(bar).toBeDefined();
    return bar as HTMLElement;
  });
}

describe("bulk action bar", () => {
  it("is icon-only with an accessible name on a phone", async () => {
    const user = userEvent.setup();
    await renderXTable();

    await user.click(screen.getByRole("checkbox", { name: "Select Ada" }));

    const bar = await findBulkBar();
    const button = within(bar).getByRole("button", { name: "Delete" });
    expect(button).not.toHaveTextContent("Delete");
  });

  it("uses the same variant for Delete on a phone and on a wide screen", async () => {
    const user = userEvent.setup();
    const phone = await renderXTable();
    await user.click(screen.getByRole("checkbox", { name: "Select Ada" }));
    const phoneVariant = within(await findBulkBar())
      .getByRole("button", { name: "Delete" })
      .getAttribute("data-variant");
    phone.unmount();

    viewport.phone = false;
    window.innerWidth = 1280;
    await renderXTable();
    await user.click(screen.getByRole("checkbox", { name: "Select row" }));
    const wideVariant = within(await findBulkBar())
      .getByRole("button", { name: "Delete" })
      .getAttribute("data-variant");

    expect(phoneVariant).toBe(wideVariant);
  });

  it("names an icon-only action after its tooltip", () => {
    render(
      <TooltipProvider>
        <DataTableActionBarAction size="icon" tooltip="Assign skills">
          <svg aria-hidden="true" />
        </DataTableActionBarAction>
      </TooltipProvider>
    );

    expect(
      screen.getByRole("button", { name: "Assign skills" })
    ).toBeInTheDocument();
  });

  it("is icon-only on a wide screen", async () => {
    viewport.phone = false;
    window.innerWidth = 1280;
    const user = userEvent.setup();
    await renderXTable();

    await user.click(screen.getByRole("checkbox", { name: "Select row" }));

    const bar = await findBulkBar();
    expect(within(bar).queryByText("Delete")).not.toBeInTheDocument();
    expect(within(bar).getAllByRole("button").length).toBeGreaterThan(1);
  });

  it("sits in the page flow, stuck to the bottom and clear of the home indicator", async () => {
    const user = userEvent.setup();
    await renderXTable();

    await user.click(screen.getByRole("checkbox", { name: "Select Ada" }));

    const bar = await findBulkBar();
    expect(bar).toHaveClass("sticky", "bottom-0");
    expect(bar).not.toHaveClass("fixed");
    expect(bar).not.toHaveClass("absolute");
    expect(bar.className).toContain("env(safe-area-inset-bottom)");
  });
});

describe("row checkbox hit area", () => {
  it("selects the row once without triggering the row click", async () => {
    viewport.phone = false;
    window.innerWidth = 1280;
    const { router } = await import("@inertiajs/react");
    const user = userEvent.setup();
    await renderXTable({
      actions: [{ action: "view" }],
      bulkDestroyUrl: "/admin/users/bulk",
    });

    const checkbox = screen.getByRole("checkbox", { name: "Select row" });
    await user.click(checkbox.closest("label") as HTMLElement);

    expect(checkbox).toBeChecked();
    expect(router.visit).not.toHaveBeenCalled();
    expect(await findBulkBar()).toHaveTextContent("1 Items");
  });
});

describe("DataTableTabs", () => {
  it("scrolls the active tab into view", () => {
    const scrollIntoView = vi.fn();
    Element.prototype.scrollIntoView = scrollIntoView;
    const tabs = Array.from({ length: 8 }, (_, index) => ({
      label: `Tab ${index + 1}`,
    }));

    render(<DataTableTabs onValueChange={vi.fn()} tabs={tabs} value="5" />);

    expect(
      screen.getByRole("tablist").closest(".overflow-x-auto")
    ).not.toBeNull();
    expect(scrollIntoView).toHaveBeenCalledWith({
      block: "nearest",
      inline: "nearest",
    });
  });

  it("scrolls the tab strip sideways only, at every width", () => {
    render(
      <DataTableTabs
        onValueChange={vi.fn()}
        tabs={[{ count: 3, label: "Alpha" }, { label: "Beta" }]}
        value="0"
      />
    );

    const strip = screen.getByRole("tablist").closest(".max-w-full");

    expect(strip).toHaveClass("scrollbar-none", "max-w-full");
    expect(strip).toHaveClass("overflow-x-auto", "overflow-y-hidden");

    const list = screen.getByRole("tablist");

    expect(list).not.toHaveClass("flex-wrap");
    expect(list).toHaveClass("h-auto");

    const active = within(list).getByRole("tab", { name: /Alpha/u });

    expect(active).toHaveClass("flex-none");

    const count = within(active).getByText("3");

    expect(count).toHaveClass("ms-1");
    expect(count).not.toHaveClass("ml-1");
  });

  it("keeps the active pill in each of two tab strips", async () => {
    const user = userEvent.setup();

    function Strip({ labels }: { labels: string[] }) {
      const [value, setValue] = useState("0");

      return (
        <DataTableTabs
          onValueChange={setValue}
          tabs={labels.map((label) => ({ label }))}
          value={value}
        />
      );
    }

    render(
      <>
        <Strip labels={["Alpha", "Beta"]} />
        <Strip labels={["One", "Two"]} />
      </>
    );

    const [first, second] = screen.getAllByRole("tablist");

    await user.click(within(second).getByRole("tab", { name: "Two" }));

    for (const list of [first, second]) {
      const selected = within(list).getByRole("tab", { selected: true });

      // The active tab still carries exactly one pill of its own.
      expect(selected.querySelectorAll("[data-layout-id]").length).toBe(1);
    }

    expect(
      first.querySelector("[data-layout-id]")?.getAttribute("data-layout-id")
    ).not.toBe(
      second.querySelector("[data-layout-id]")?.getAttribute("data-layout-id")
    );
  });
});

describe("header buttons", () => {
  it("labels the Export button and hides its text below md", async () => {
    const { AbilityProvider } = await import("@/provider/ability");
    const { Entity } = await import("@/lib/permissions");
    const { XDataTable } = await import("@/components/x/table/x-data-table");

    render(
      <AbilityProvider>
        <XDataTable
          columns={[{ accessorKey: "name", header: "Name", id: "name" }]}
          data={
            {
              meta: {
                currentPage: 1,
                from: 1,
                lastPage: 1,
                perPage: 10,
                perPageOptions: [10],
                to: 1,
                total: 1,
              },
              rows: [{ name: "Ada", uuid: "u1" }],
              state: { filter: {}, page: 1, perPage: 10, sort: null, tab: {} },
            } as never
          }
          entity={Entity.Users}
          exportUrl="/export"
          title="People"
        />
      </AbilityProvider>
    );

    const button = screen.getByRole("button", { name: "Export" });
    expect(button.querySelector("span")).toHaveClass(
      "sr-only",
      "md:not-sr-only"
    );
  });
});

function DensityHarness({ layout = "table" }: { layout?: "table" | "cards" }) {
  const { table } = useDataTable<Person>({
    columns,
    data: ROWS,
    getRowId: (row) => String(row.id),
    initialState: { pagination: { pageIndex: 0, pageSize: 10 } },
    pageCount: 1,
  });

  return (
    <TooltipProvider>
      <DataTable isSelectable layout={layout} table={table} totalCount={1}>
        <div data-testid="toolbar">
          <DataTableViewOptions table={table} />
        </div>
      </DataTable>
    </TooltipProvider>
  );
}

async function chooseDensity(label: "Comfortable" | "Compact") {
  const user = userEvent.setup();

  if (!screen.queryByRole("group", { name: "Density" })) {
    await user.click(screen.getByRole("combobox", { name: "Toggle columns" }));
  }
  await user.click(
    within(await screen.findByRole("group", { name: "Density" })).getByRole(
      "button",
      { name: label }
    )
  );
}

describe("density", () => {
  beforeEach(() => {
    viewport.phone = false;
    window.innerWidth = 1280;
  });

  it("switches tbody data-density from the View options toggle", async () => {
    render(<DensityHarness />);

    const body = document.querySelector("tbody") as HTMLElement;
    expect(body).not.toHaveAttribute("data-density");

    await chooseDensity("Compact");
    expect(body).toHaveAttribute("data-density", "compact");

    await chooseDensity("Comfortable");
    expect(body).not.toHaveAttribute("data-density");
  });

  it("marks the active density as pressed", async () => {
    render(<DensityHarness />);

    await chooseDensity("Compact");

    const group = await screen.findByRole("group", { name: "Density" });
    expect(
      within(group).getByRole("button", { name: "Compact" })
    ).toHaveAttribute("aria-pressed", "true");
    expect(
      within(group).getByRole("button", { name: "Comfortable" })
    ).toHaveAttribute("aria-pressed", "false");
  });

  it("never puts data-density on the toolbar or pagination", async () => {
    render(<DensityHarness />);
    await chooseDensity("Compact");

    for (const node of [
      screen.getByTestId("toolbar"),
      document.querySelector('[data-slot="data-table-pagination"]'),
    ]) {
      expect((node as HTMLElement).closest("[data-density]")).toBeNull();
    }
    expect(document.querySelectorAll("[data-density]")).toHaveLength(1);
  });

  it("gives cells the compact padding only inside the compact body", () => {
    render(<DensityHarness />);

    const cell = document.querySelector("tbody td") as HTMLElement;
    expect(cell.className).toContain("group-data-[density=compact]/body:py-1");
  });

  it("gives cards the compact padding", async () => {
    render(<DensityHarness layout="cards" />);

    const list = document.querySelector("ul") as HTMLElement;
    expect(list).not.toHaveAttribute("data-density");
    expect(list).toHaveClass("group/cards");

    await chooseDensity("Compact");
    expect(list).toHaveAttribute("data-density", "compact");

    const card = screen.getByRole("article");
    expect(card.className).toContain("group-data-[density=compact]/cards:p-2");
  });

  it("keeps the choice across a remount", async () => {
    const first = render(<DensityHarness />);
    await chooseDensity("Compact");
    first.unmount();

    render(<DensityHarness />);

    expect(document.querySelector("tbody")).toHaveAttribute(
      "data-density",
      "compact"
    );
  });

  it("ignores an invalid stored density", () => {
    localStorage.setItem("x:table-density", JSON.stringify("huge"));

    render(<DensityHarness />);

    expect(document.querySelector("tbody")).not.toHaveAttribute("data-density");
  });
});

const wideColumns: AppColumnDef<Person & { city: string; email: string }>[] = [
  { accessorKey: "name", header: "Name", id: "name" },
  { accessorKey: "email", header: "Email", id: "email" },
  { accessorKey: "city", header: "City", id: "city" },
];

describe("card fields", () => {
  function CardFieldsHarness({ phone }: { phone: boolean }) {
    viewport.phone = phone;
    const [cardFields, setCardFields] = useState<string[] | null>(null);
    const { table } = useDataTable({
      columns: wideColumns,
      data: [{ city: "Pune", email: "a@x.test", id: 1, name: "Ada" }],
      getRowId: (row) => String(row.id),
      initialState: { pagination: { pageIndex: 0, pageSize: 10 } },
      pageCount: 1,
    });

    return (
      <DataTable
        cardFields={cardFields}
        layout={phone ? "cards" : "table"}
        table={table}
        totalCount={1}
      >
        <DataTableViewOptions
          cardFields={cardFields}
          layout={phone ? "cards" : "table"}
          onCardFieldsChange={setCardFields}
          table={table}
        />
      </DataTable>
    );
  }

  it("titles the phone View options Card fields and lists data columns except the title", async () => {
    const user = userEvent.setup();
    render(<CardFieldsHarness phone />);

    await user.click(
      screen.getByRole("combobox", { name: "Toggle card fields" })
    );

    expect(screen.getByText("Card fields")).toBeVisible();
    expect(screen.queryByRole("option", { name: /name/iu })).toBeNull();
    expect(screen.getByRole("option", { name: /email/iu })).toBeVisible();
    expect(screen.getByRole("option", { name: /city/iu })).toBeVisible();
  });

  it("starts from the default roles, then follows ticks", async () => {
    const user = userEvent.setup();
    render(<CardFieldsHarness phone />);
    const card = screen.getByRole("article");
    expect(within(card).getByText("email")).toBeVisible();

    await user.click(
      screen.getByRole("combobox", { name: "Toggle card fields" })
    );
    await user.click(screen.getByRole("option", { name: /email/iu }));

    expect(within(card).queryByText("email")).toBeNull();
    expect(within(card).getByText("city")).toBeVisible();
  });

  it("keeps Columns, with the title column included, on desktop", async () => {
    const user = userEvent.setup();
    render(<CardFieldsHarness phone={false} />);

    await user.click(screen.getByRole("combobox", { name: "Toggle columns" }));

    expect(screen.queryByText("Card fields")).toBeNull();
    expect(screen.getByRole("option", { name: /name/iu })).toBeVisible();
  });
});
