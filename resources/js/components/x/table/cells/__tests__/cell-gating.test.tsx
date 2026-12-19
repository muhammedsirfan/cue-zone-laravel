import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

let currentPermissions: string[] = [];

vi.mock("@inertiajs/react", () => ({
  useHttp: () => ({
    errors: {},
    patch: vi.fn(),
    processing: false,
    setData: vi.fn(),
  }),
  usePage: () => ({ props: { auth: { permissions: currentPermissions } } }),
}));

const { CardLayoutContext } = await import(
  "@/components/vendor/data-table/data-table-cards"
);
const { DateCell } = await import("../date-cell");
const { EditableTextCell } = await import("../editable-text-cell");
const { SelectCell } = await import("../select-cell");
const { SwitchCell } = await import("../switch-cell");
const { CellEntityContext } = await import("../use-cell-editable");
const { AbilityProvider } = await import("@/provider/ability");
const { Entity } = await import("@/lib/permissions");

function renderCell(permissions: string[]) {
  currentPermissions = permissions;

  return render(
    <AbilityProvider>
      <CellEntityContext.Provider value={Entity.Users}>
        <SwitchCell field="status" url="/admin/users/1/cell" value />
      </CellEntityContext.Provider>
    </AbilityProvider>
  );
}

describe("inline cell gating", () => {
  it("disables the switch without the entity's update permission", () => {
    renderCell(["read.users"]);

    // base-ui renders the switch as a span, so it signals disabled state via
    // `aria-disabled` rather than the native attribute.
    expect(screen.getByRole("switch")).toHaveAttribute("aria-disabled", "true");
  });

  it("enables the switch when the user may update the entity", () => {
    renderCell(["read.users", "update.users"]);

    expect(screen.getByRole("switch")).not.toHaveAttribute(
      "aria-disabled",
      "true"
    );
  });

  it("names the select cell's dropdown after its column", () => {
    currentPermissions = ["read.users", "update.users"];

    render(
      <AbilityProvider>
        <CellEntityContext.Provider value={Entity.Users}>
          <SelectCell
            field="category"
            label="Category"
            options={[{ label: "Shoes", value: "shoes" }]}
            url="/c"
            value="shoes"
          />
        </CellEntityContext.Provider>
      </AbilityProvider>
    );

    expect(
      screen.getByRole("combobox", { name: "Category" })
    ).toBeInTheDocument();
  });

  it("renders every editable cell as a plain value inside a phone card", () => {
    currentPermissions = ["read.users", "update.users"];

    render(
      <AbilityProvider>
        <CellEntityContext.Provider value={Entity.Users}>
          <CardLayoutContext.Provider value>
            <EditableTextCell field="name" url="/c" value="Runner" />
            <SelectCell
              field="category"
              label="Status"
              options={[{ label: "Shoes", value: "shoes" }]}
              url="/c"
              value="shoes"
            />
            <DateCell field="released" url="/c" value="2026-01-05" />
            <SwitchCell field="status" url="/c" value />
          </CardLayoutContext.Provider>
        </CellEntityContext.Provider>
      </AbilityProvider>
    );

    expect(screen.getByText("Runner")).toBeInTheDocument();
    expect(screen.getByText("Shoes")).toBeInTheDocument();
    expect(screen.getByText("On")).toBeInTheDocument();
    expect(screen.getByText("05 Jan 2026")).toBeInTheDocument();
    expect(screen.queryByRole("button")).toBeNull();
    expect(screen.queryByRole("combobox")).toBeNull();
    expect(screen.queryByRole("switch")).toBeNull();
    expect(screen.queryByRole("textbox")).toBeNull();
  });

  it("shows a dash, not the picker prompt, for an empty date in a card", () => {
    currentPermissions = ["read.users", "update.users"];

    render(
      <AbilityProvider>
        <CellEntityContext.Provider value={Entity.Users}>
          <CardLayoutContext.Provider value>
            <DateCell field="released" url="/c" value={null} />
          </CardLayoutContext.Provider>
        </CellEntityContext.Provider>
      </AbilityProvider>
    );

    expect(screen.getByText("—")).toBeInTheDocument();
    expect(screen.queryByText("Pick a date")).toBeNull();
  });
});
