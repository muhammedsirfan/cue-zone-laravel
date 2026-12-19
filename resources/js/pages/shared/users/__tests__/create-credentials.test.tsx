import {
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";

type EditRow = {
  email: string;
  id: number;
  name: string;
  role: string;
  status: number;
  uuid: string;
};

vi.mock("@inertiajs/react", async () => {
  const React = await import("react");

  type Transform = (data: Record<string, unknown>) => object;
  type SubmitOptions = {
    onFinish?: () => void;
    onSuccess?: (page: unknown) => void;
  };

  return {
    router: {
      get: vi.fn(),
      on: vi.fn(() => () => undefined),
      post: vi.fn(),
    },
    useForm: (
      _method: unknown,
      _url: unknown,
      initialData: Record<string, unknown>
    ) => {
      const [data, setData] = React.useState(initialData);
      const transform = React.useRef<Transform | null>(null);

      return {
        clearErrors: vi.fn(),
        data,
        errors: {},
        forgetError: vi.fn(),
        hasErrors: false,
        invalid: () => false,
        isDirty: false,
        processing: false,
        progress: null,
        recentlySuccessful: false,
        reset: vi.fn(),
        resetAndClearErrors: vi.fn(),
        setData,
        setDefaults: vi.fn(),
        setValidationTimeout: vi.fn(),
        submit: (options: SubmitOptions) => {
          const payload = transform.current ? transform.current(data) : data;
          options.onSuccess?.(payload);
          options.onFinish?.();
        },
        touch: vi.fn(),
        touched: () => false,
        transform: (callback: Transform) => {
          transform.current = callback;
        },
        valid: () => false,
        validating: false,
        wasSuccessful: false,
      };
    },
    usePage: () => ({ props: {} }),
  };
});

vi.mock("@/hooks/use-app-tool", () => ({ useAppTool: vi.fn() }));

vi.mock("@/hooks/use-panel-routes", () => ({
  usePanelRoutes: () => ({
    roles: { search: { url: () => "/roles/search" } },
    users: {
      cell: (uuid: string) => ({ url: `/users/${uuid}/cell` }),
      destroy: (uuid: string) => ({ url: `/users/${uuid}` }),
      export: { url: () => "/users/export" },
      index: { url: () => "/users" },
      store: { url: () => "/users" },
      update: (uuid: string) => ({ url: `/users/${uuid}` }),
    },
  }),
}));

vi.mock("@/components/x/page/x-page", () => ({
  XPage: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));

vi.mock("@/components/x/table/x-data-table", () => ({
  XDataTable: ({
    actions = [],
    titleButtons = [],
  }: {
    actions?: {
      action: string;
      onClick?: (row: EditRow) => void;
    }[];
    titleButtons?: { label: string; onClick: () => void }[];
  }) => (
    <div>
      {titleButtons.map((button) => (
        <button key={button.label} onClick={button.onClick} type="button">
          {button.label}
        </button>
      ))}
      {actions.map((action) =>
        action.action === "edit" && action.onClick ? (
          <button
            key={action.action}
            onClick={() =>
              action.onClick?.({
                email: "ada@example.test",
                id: 1,
                name: "Ada Lovelace",
                role: "admin",
                status: 1,
                uuid: "ada-uuid",
              })
            }
            type="button"
          >
            Edit row
          </button>
        ) : null
      )}
    </div>
  ),
}));

const { default: Users } = await import("../index");

const writeText = vi.fn();

beforeEach(() => {
  writeText.mockReset().mockResolvedValue(undefined);
  Object.defineProperty(navigator, "clipboard", {
    configurable: true,
    value: { writeText },
  });
});

function openCreateForm(email: string) {
  fireEvent.click(screen.getByRole("button", { name: "Create User" }));
  fireEvent.change(screen.getByLabelText(/email/iu), {
    target: { value: email },
  });
  fireEvent.click(screen.getByRole("button", { name: "Generate" }));

  return (screen.getByLabelText(/password/iu) as HTMLInputElement).value;
}

function createUser(email: string) {
  const password = openCreateForm(email);

  fireEvent.click(screen.getByRole("button", { name: "Submit" }));

  return password;
}

describe("Users create credentials", () => {
  it("opens the credentials dialog with the submitted email and password", async () => {
    render(<Users />);

    const password = createUser("jane@example.test");
    const dialog = await screen.findByRole("dialog", { name: "Credentials" });

    expect(password).toHaveLength(16);
    expect(within(dialog).getByText("jane@example.test")).toBeInTheDocument();
    expect(within(dialog).getByText(password)).toBeInTheDocument();
    expect(
      within(dialog).getByText(`${window.location.origin}/login`)
    ).toBeInTheDocument();
  });

  it("copies the new user's sign-in details", async () => {
    render(<Users />);

    const password = createUser("jane@example.test");
    const dialog = await screen.findByRole("dialog", { name: "Credentials" });

    fireEvent.click(within(dialog).getByRole("button", { name: "Copy" }));

    await waitFor(() =>
      expect(writeText).toHaveBeenCalledWith(
        `Login: ${window.location.origin}/login\nEmail: jane@example.test\nPassword: ${password}`
      )
    );
  });

  it("forgets the password once the dialog closes", async () => {
    render(<Users />);

    const password = createUser("jane@example.test");
    const dialog = await screen.findByRole("dialog", { name: "Credentials" });

    fireEvent.click(within(dialog).getByRole("button", { name: "Close" }));

    await waitFor(() =>
      expect(
        screen.queryByRole("dialog", { name: "Credentials" })
      ).not.toBeInTheDocument()
    );
    expect(screen.queryByText(password)).not.toBeInTheDocument();
  });

  it("does not open the dialog after an edit", async () => {
    render(<Users />);

    fireEvent.click(screen.getByRole("button", { name: "Edit row" }));
    fireEvent.change(screen.getByLabelText("Password"), {
      target: { value: "Edited#123" },
    });
    fireEvent.click(screen.getByRole("button", { name: "Submit" }));

    await waitFor(() =>
      expect(
        screen.queryByRole("dialog", { name: "Edit User" })
      ).not.toBeInTheDocument()
    );
    expect(
      screen.queryByRole("dialog", { name: "Credentials" })
    ).not.toBeInTheDocument();
  });
});
