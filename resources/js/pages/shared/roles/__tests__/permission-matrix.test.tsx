import { fireEvent, render, screen, within } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

let mobile = false;
vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => mobile }));

const { PermissionMatrix } = await import("../_components/permission-matrix");

const ACTIONS = [
  {
    action: "create",
    description: "Add new records.",
    kind: "Records",
    label: "Create",
  },
  {
    action: "read",
    description: "See the list and open records.",
    kind: "Records",
    label: "Read",
  },
  {
    action: "impersonate",
    description: "Sign in as another user to see what they see.",
    kind: "Special",
    label: "Impersonate",
  },
];
const GROUPS = [
  {
    entities: [
      {
        actions: [
          { action: "create", id: 1, name: "create.users" },
          { action: "read", id: 2, name: "read.users" },
          { action: "impersonate", id: 3, name: "impersonate.users" },
        ],
        description: "Manage user accounts, and sign in as another user.",
        key: "users",
        label: "Users",
      },
    ],
    label: "Access control",
  },
];

function renderMatrix(selected: number[] = [], onChange = vi.fn()) {
  render(
    <PermissionMatrix
      actions={ACTIONS}
      groups={GROUPS}
      onChange={onChange}
      selected={selected}
    />
  );
  return onChange;
}

beforeEach(() => {
  mobile = false;
  localStorage.clear();
});

describe("PermissionMatrix", () => {
  it("shows a heading per group and the entity description", () => {
    renderMatrix();
    expect(
      screen.getByRole("heading", { name: "Access control" })
    ).toBeInTheDocument();
    expect(
      screen.getByText("Manage user accounts, and sign in as another user.")
    ).toBeInTheDocument();
  });

  it("groups action columns under Records and Special", () => {
    renderMatrix();
    expect(
      screen.getByRole("columnheader", { name: "Records" })
    ).toHaveAttribute("colspan", "2");
    expect(
      screen.getByRole("columnheader", { name: "Special" })
    ).toHaveAttribute("colspan", "1");
  });

  it("selects a whole group", () => {
    const onChange = renderMatrix();
    fireEvent.click(
      screen.getByRole("checkbox", {
        name: "Select all Access control permissions",
      })
    );
    expect(onChange).toHaveBeenCalledWith([1, 2, 3]);
  });

  it("explains each permission type in the legend, and remembers collapsing it", () => {
    renderMatrix();
    const legend = screen.getByRole("region", {
      name: "What each permission allows",
    });
    expect(
      within(legend).getByText("Sign in as another user to see what they see.")
    ).toBeInTheDocument();
    fireEvent.click(within(legend).getByRole("button", { name: /hide/iu }));
    expect(localStorage.getItem("permission-legend-collapsed")).toBe("1");
  });

  it("describes a column on keyboard focus", async () => {
    renderMatrix();
    screen.getByRole("button", { name: "Impersonate" }).focus();
    expect(await screen.findByRole("tooltip")).toHaveTextContent(
      "Sign in as another user"
    );
  });

  it("renders a card per entity on phones", () => {
    mobile = true;
    renderMatrix([2]);
    expect(screen.queryByRole("table")).not.toBeInTheDocument();
    const card = screen.getByRole("group", { name: "Users" });
    expect(
      within(card).getByRole("checkbox", { name: "Read Users" })
    ).toBeChecked();
    expect(within(card).getByText("Records")).toBeInTheDocument();
    expect(within(card).getByText("Special")).toBeInTheDocument();
  });

  it("toggles a phone permission when its label text is tapped", () => {
    mobile = true;
    const onChange = renderMatrix([2]);
    const card = screen.getByRole("group", { name: "Users" });
    fireEvent.click(within(card).getByText("Create"));
    expect(onChange).toHaveBeenCalledWith([2, 1]);
  });

  it("gives every group table the same columns so they line up", () => {
    render(
      <PermissionMatrix
        actions={ACTIONS}
        groups={[
          GROUPS[0],
          {
            entities: [
              {
                actions: [{ action: "read", id: 9, name: "read.reports" }],
                description: "Reports.",
                key: "reports",
                label: "Reports",
              },
            ],
            label: "General",
          },
        ]}
        onChange={vi.fn()}
        selected={[]}
      />
    );

    const [first, second] = screen.getAllByRole("table");

    expect(within(first).getAllByRole("columnheader")).toHaveLength(
      within(second).getAllByRole("columnheader").length
    );
    expect(
      within(second).queryByRole("checkbox", {
        name: "Select all Create permissions in General",
      })
    ).toBeNull();
  });

  it("shows locked permissions checked and disabled, and toggles only the rest", () => {
    const onChange = vi.fn();
    render(
      <PermissionMatrix
        actions={ACTIONS}
        groups={GROUPS}
        lockedIds={[2]}
        onChange={onChange}
        selected={[2]}
      />
    );

    const locked = screen.getByRole("checkbox", { name: "Read Users" });
    expect(locked).toBeChecked();
    expect(locked).toHaveAttribute("aria-disabled", "true");

    fireEvent.click(locked);
    expect(onChange).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole("checkbox", { name: "Create Users" }));
    expect(onChange).toHaveBeenCalledWith([2, 1]);
  });

  it("leaves locked permissions alone when a whole group is cleared", () => {
    const onChange = vi.fn();
    render(
      <PermissionMatrix
        actions={ACTIONS}
        groups={GROUPS}
        lockedIds={[2]}
        onChange={onChange}
        selected={[1, 2, 3]}
      />
    );

    fireEvent.click(
      screen.getByRole("checkbox", {
        name: "Select all Access control permissions",
      })
    );
    expect(onChange).toHaveBeenCalledWith([2]);
  });
});
