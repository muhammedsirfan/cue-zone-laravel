import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { beforeEach, describe, expect, it, vi } from "vitest";

const mocks = vi.hoisted(() => ({ get: vi.fn(), url: "/admin/users" }));

vi.mock("@/hooks/use-mobile", () => ({
  useIsMobile: (breakpoint = 1024) => window.innerWidth < breakpoint,
}));

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({
    children,
    href,
    ...rest
  }: {
    children?: React.ReactNode;
    href: string;
  }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: {
    delete: vi.fn(),
    get: mocks.get,
    on: () => () => undefined,
    post: vi.fn(),
    reload: vi.fn(),
    replace: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users", "update.users"] },
      datatable: { perPage: 10 },
    },
    url: mocks.url,
  }),
}));

const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

type Row = { name: string; note: string; uuid: string; paid: boolean };

const rowsFor = (rows: Row[]) => ({
  meta: {
    currentPage: 1,
    from: 1,
    lastPage: 1,
    perPage: 10,
    perPageOptions: [10, 25, 50],
    to: rows.length,
    total: rows.length,
  },
  rows,
  state: {
    filter: {},
    page: 1,
    perPage: 10,
    sort: null as string | null,
    tab: {} as Record<string, string>,
  },
});

const ROW: Row = { name: "Ada", note: "Secret note", paid: false, uuid: "u1" };

function renderTable(props: Record<string, unknown>, data = rowsFor([ROW])) {
  return render(
    <AbilityProvider>
      <XDataTable<Row>
        columns={[]}
        data={data as never}
        entity={Entity.Users}
        routeUrl="/admin/users"
        {...props}
      />
    </AbilityProvider>
  );
}

const NAME = { accessorKey: "name", header: "Name", id: "name" };

beforeEach(() => {
  mocks.get.mockClear();
  mocks.url = "/admin/users";
  window.innerWidth = 1280;
});

describe("meta.sortIds", () => {
  const combined = {
    accessorKey: "name",
    enableSorting: true,
    header: "Ticket",
    id: "name",
    meta: {
      sortIds: [
        { id: "number", label: "Number" },
        { id: "created_at", label: "Created" },
      ],
    },
  };

  it("offers an asc and desc pair per sort id", async () => {
    renderTable({ columns: [combined] });

    await userEvent.click(screen.getByRole("button", { name: /Ticket/u }));

    for (const label of ["Number", "Created"]) {
      expect(
        await screen.findByRole("menuitem", { name: `${label}: Asc` })
      ).toBeInTheDocument();
      expect(
        screen.getByRole("menuitem", { name: `${label}: Desc` })
      ).toBeInTheDocument();
    }
  });

  it("sorts the table by the chosen id", async () => {
    renderTable({ columns: [combined] });

    await userEvent.click(screen.getByRole("button", { name: /Ticket/u }));
    await userEvent.click(
      await screen.findByRole("menuitem", { name: "Created: Desc" })
    );

    expect(mocks.get).toHaveBeenCalled();
    const [, query] = mocks.get.mock.calls.at(-1) as [
      string,
      { sort?: string },
    ];
    expect(query.sort).toBe("-created_at");
  });

  it("counts as sortable without enableSorting", async () => {
    renderTable({ columns: [{ ...combined, enableSorting: undefined }] });

    await userEvent.click(screen.getByRole("button", { name: /Ticket/u }));

    expect(
      await screen.findByRole("menuitem", { name: "Number: Asc" })
    ).toBeInTheDocument();
  });

  it("keeps the single Asc/Desc menu when absent", async () => {
    renderTable({
      columns: [{ ...combined, meta: undefined }],
    });

    await userEvent.click(screen.getByRole("button", { name: /Ticket/u }));

    expect(
      await screen.findByRole("menuitem", { name: "Asc" })
    ).toBeInTheDocument();
  });
});

describe("meta.hideOnFilteredTab", () => {
  const tabs = [
    { key: "all", label: "All" },
    { filter: { id: "note", value: "a" }, key: "a", label: "Tab A" },
    { filter: { id: "note", value: "b" }, key: "b", label: "Tab B" },
  ];
  const columns = [
    NAME,
    {
      accessorKey: "note",
      header: "Note",
      id: "note",
      meta: { hideOnFilteredTab: true },
    },
  ];

  it.each(["a", "b"])(
    "hides the column while a tab filters on it (%s)",
    (value) => {
      mocks.url = `/admin/users?tab[note]=${value}`;
      renderTable({ columns, tabs });

      expect(screen.queryByText("Secret note")).not.toBeInTheDocument();
    }
  );

  it("keeps it on the all tab", () => {
    renderTable({ columns, tabs });

    expect(screen.getByText("Secret note")).toBeInTheDocument();
  });

  it("keeps it while a tab filters on another column", () => {
    mocks.url = "/admin/users?tab[name]=Ada";
    renderTable({
      columns,
      tabs: [
        ...tabs,
        { filter: { id: "name", value: "Ada" }, key: "n", label: "Name tab" },
      ],
    });

    expect(screen.getByText("Secret note")).toBeInTheDocument();
  });
});

describe("a primary row action", () => {
  const primary = vi.fn();
  const actions = [
    { action: "custom", name: "Collect", onClick: primary, primary: true },
    {
      action: "custom",
      name: "Hidden primary",
      onClick: vi.fn(),
      primary: true,
      show: () => false,
    },
    { action: "custom", name: "Other", onClick: vi.fn() },
  ];

  it("renders once as a labelled button", async () => {
    renderTable({ actions, columns: [NAME] });

    const buttons = screen.getAllByRole("button", { name: "Collect" });
    expect(buttons).toHaveLength(1);
    expect(buttons[0]).toHaveTextContent("Collect");

    await userEvent.click(buttons[0]);
    expect(primary).toHaveBeenCalledOnce();
  });

  it("skips a primary action hidden for the row and takes the next one", () => {
    renderTable({
      actions: [
        { ...actions[1], primary: true },
        { ...actions[0], name: "Confirm" },
      ],
      columns: [NAME],
    });

    expect(screen.getByRole("button", { name: "Confirm" })).toHaveTextContent(
      "Confirm"
    );
    expect(screen.queryByText("Hidden primary")).not.toBeInTheDocument();
  });

  it("stays out of the phone card menu and sits beside it", async () => {
    window.innerWidth = 400;
    renderTable({ actions, columns: [NAME] });

    expect(screen.getByRole("button", { name: "Collect" })).toBeInTheDocument();

    await userEvent.click(
      screen.getByRole("button", { name: /Actions for Ada/u })
    );

    expect(
      await screen.findByRole("menuitem", { name: "Other" })
    ).toBeVisible();
    expect(
      screen.queryByRole("menuitem", { name: "Collect" })
    ).not.toBeInTheDocument();
  });

  it("keeps permission gating: a delete action without the right stays hidden", () => {
    renderTable({
      actions: [{ action: "delete", primary: true }],
      columns: [NAME],
    });

    expect(screen.queryByRole("button", { name: "Delete" })).toBeNull();
  });
  it("hides a row-hidden primary action on a phone card too", async () => {
    window.innerWidth = 400;
    renderTable({
      actions: [
        {
          action: "custom",
          name: "Collect",
          onClick: vi.fn(),
          primary: true,
          show: () => false,
        },
        { action: "custom", name: "Other", onClick: vi.fn() },
      ],
      columns: [NAME],
    });

    expect(screen.queryByRole("button", { name: "Collect" })).toBeNull();

    await userEvent.click(
      screen.getByRole("button", { name: /Actions for Ada/u })
    );

    expect(
      await screen.findByRole("menuitem", { name: "Other" })
    ).toBeVisible();
    expect(screen.queryByText("Collect")).not.toBeInTheDocument();
  });

  it("keeps permission gating on a phone card", () => {
    window.innerWidth = 400;
    renderTable({
      actions: [{ action: "delete", primary: true }],
      columns: [NAME],
    });

    expect(screen.queryByRole("button", { name: "Delete" })).toBeNull();
    expect(
      screen.queryByRole("button", { name: /Actions for Ada/u })
    ).toBeNull();
  });
});
