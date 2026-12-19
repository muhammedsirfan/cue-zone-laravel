import { render, screen, within } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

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
    get: vi.fn(),
    on: () => () => undefined,
    post: vi.fn(),
    reload: vi.fn(),
    visit: vi.fn(),
  },
  useHttp: () => ({ post: vi.fn(), setData: vi.fn() }),
  usePage: () => ({
    props: {
      auth: { panel: "admin", permissions: ["read.users", "create.users"] },
      datatable: { perPage: 10 },
    },
    url: "/admin/users",
  }),
}));

const { XPage } = await import("@/components/x/page/x-page");
const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");
const { XDataTable } = await import("../x-data-table");

type User = { id: number; uuid: string; name: string };

const DATA = {
  meta: {
    currentPage: 1,
    from: 1,
    lastPage: 1,
    perPage: 10,
    perPageOptions: [10, 25, 50],
    to: 1,
    total: 1,
  },
  rows: [{ id: 1, name: "Ada", uuid: "aaa" }] as User[],
  state: {
    filter: {},
    page: 1,
    perPage: 10,
    sort: null,
    tab: {},
  },
};

const COLUMNS = [
  { accessorKey: "name", enableSorting: true, header: "Name", id: "name" },
];

function Table() {
  return (
    <AbilityProvider>
      <XDataTable
        columns={COLUMNS}
        data={DATA}
        entity={Entity.Users}
        exportUrl="/admin/users/export"
        title="Users"
        titleButtons={[{ link: "/admin/users/create", type: "create" }]}
      />
    </AbilityProvider>
  );
}

describe("a titled table inside an XPage", () => {
  it("puts its title in the page header", () => {
    render(
      <XPage>
        <Table />
      </XPage>
    );

    expect(
      within(screen.getByRole("banner")).getByRole("heading", { level: 1 })
    ).toHaveTextContent("Users");
  });

  it("puts its header buttons in the page header", async () => {
    render(
      <XPage>
        <Table />
      </XPage>
    );

    const header = screen.getByRole("banner");
    expect(await within(header).findByRole("button", { name: "Export" })).toBe(
      screen.getByRole("button", { name: "Export" })
    );
    expect(
      within(header).getByRole("link", { name: "Create" })
    ).toHaveAttribute("href", "/admin/users/create");
  });

  it("leaves no title or buttons behind in the body", async () => {
    render(
      <XPage>
        <Table />
      </XPage>
    );

    await screen.findByRole("button", { name: "Export" });

    expect(screen.getAllByRole("heading", { level: 1 })).toHaveLength(1);
    expect(screen.getAllByRole("button", { name: "Export" })).toHaveLength(1);
  });
});

describe("a titled table inside an XPage with its own title", () => {
  it("keeps its title in the body and its buttons in the header", async () => {
    render(
      <XPage title="Team">
        <Table />
      </XPage>
    );

    const header = screen.getByRole("banner");
    expect(within(header).getByRole("heading", { level: 1 })).toHaveTextContent(
      "Team"
    );
    expect(screen.getByRole("heading", { level: 2 })).toHaveTextContent(
      "Users"
    );
    expect(
      await within(header).findByRole("button", { name: "Export" })
    ).toBeInTheDocument();
    expect(screen.getAllByRole("button", { name: "Export" })).toHaveLength(1);
  });
});

describe("a titled table outside an XPage", () => {
  it("renders the title and buttons in place", () => {
    render(<Table />);

    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Users"
    );
    expect(screen.getByRole("button", { name: "Export" })).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Create" })).toBeInTheDocument();
  });
});
