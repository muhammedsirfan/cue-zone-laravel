import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { useState } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";

type Listener = (event: unknown) => void;
type PostOptions = {
  onError?: (errors: Record<string, string>) => void;
  onSuccess?: (data: unknown, response: { status: number }) => void;
};

const listeners = new Map<string, Listener[]>();

// The dialog mounts both flows, and each registers its own watcher.
const emit = (name: string, event: unknown) => {
  for (const listener of listeners.get(name) ?? []) {
    listener(event);
  }
};
const visit = vi.fn();
const post =
  vi.fn<
    (url: string, password: string, options: PostOptions) => Promise<void>
  >();

vi.mock("@inertiajs/react", () => ({
  router: {
    on: (name: string, listener: Listener) => {
      listeners.set(name, [...(listeners.get(name) ?? []), listener]);

      return () => listeners.delete(name);
    },
    visit: (...args: unknown[]) => visit(...args),
  },
  useHttp: (_method: string, _url: string, initial: { password: string }) => {
    const [data, setData] = useState(initial);
    const [processing, setProcessing] = useState(false);

    return {
      data,
      post: async (url: string, options: PostOptions) => {
        setProcessing(true);
        try {
          await post(url, data.password, options);
        } finally {
          setProcessing(false);
        }
      },
      processing,
      resetAndClearErrors: () => setData(initial),
      setData: (_key: string, value: string) => setData({ password: value }),
    };
  },
}));

const info = vi.fn();
vi.mock("@/lib/toast", () => ({
  toast: { info: (...args: unknown[]) => info(...args) },
}));

const { PasswordConfirmDialog } = await import("../password-confirm-dialog");

const refusedVisit = {
  data: { name: "Supervisor" },
  id: "v1",
  method: "post",
  url: new URL("https://app.test/admin/roles"),
};

function refuseWrite() {
  act(() => {
    emit("start", { detail: { visit: refusedVisit } });
    emit("httpException", {
      detail: { response: { data: { confirm: true }, status: 423 } },
      preventDefault: vi.fn(),
    });
  });
}

const passwordInput = () =>
  screen.getByLabelText(/^password/iu, { selector: "input" });

beforeEach(() => {
  listeners.clear();
  visit.mockReset();
  info.mockReset();
  post.mockReset().mockImplementation((_url, _password, options) => {
    options.onSuccess?.(null, { status: 204 });

    return Promise.resolve();
  });
});

describe("PasswordConfirmDialog", () => {
  it("tells the user to repeat the action when the refused write is ambiguous", async () => {
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    act(() => {
      emit("start", { detail: { visit: refusedVisit } });
      emit("start", {
        detail: { visit: { ...refusedVisit, id: "v2" } },
      });
      emit("httpException", {
        detail: { response: { data: { confirm: true }, status: 423 } },
        preventDefault: vi.fn(),
      });
    });

    await user.type(passwordInput(), "secret-pass");
    await user.click(
      screen.getByRole("button", { name: "Confirm and continue" })
    );

    await waitFor(() =>
      expect(info).toHaveBeenCalledWith(
        "Password confirmed. Repeat the action to continue."
      )
    );
    expect(visit).not.toHaveBeenCalled();
  });

  it("stays closed until the server refuses a write with the confirm 423", () => {
    render(<PasswordConfirmDialog />);

    expect(screen.queryByRole("dialog")).not.toBeInTheDocument();

    refuseWrite();

    expect(
      screen.getByRole("dialog", { name: "Confirm your password" })
    ).toBeInTheDocument();
    expect(passwordInput()).toHaveAttribute("autocomplete", "current-password");
  });

  it("confirms as JSON, then re-runs the refused visit once with its method and data", async () => {
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    refuseWrite();

    await user.type(passwordInput(), "secret-pass");
    await user.click(
      screen.getByRole("button", { name: "Confirm and continue" })
    );

    await waitFor(() => expect(visit).toHaveBeenCalledOnce());
    expect(post).toHaveBeenCalledOnce();
    expect(post.mock.calls[0][0]).toBe("/confirm-password");
    expect(post.mock.calls[0][1]).toBe("secret-pass");
    expect(visit).toHaveBeenCalledWith(
      "https://app.test/admin/roles",
      expect.objectContaining({ data: { name: "Supervisor" }, method: "post" })
    );
    await waitFor(() =>
      expect(screen.queryByRole("dialog")).not.toBeInTheDocument()
    );
  });

  it("clears the typed password once the dialog closes", async () => {
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    refuseWrite();
    await user.type(passwordInput(), "secret-pass");
    await user.click(
      screen.getByRole("button", { name: "Confirm and continue" })
    );
    await waitFor(() => expect(visit).toHaveBeenCalled());

    refuseWrite();

    expect(passwordInput()).toHaveValue("");
  });

  it("does not re-run the visit when cancelled", async () => {
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    refuseWrite();

    await user.click(screen.getByRole("button", { name: "Cancel" }));

    await waitFor(() =>
      expect(screen.queryByRole("dialog")).not.toBeInTheDocument()
    );
    expect(post).not.toHaveBeenCalled();
    expect(visit).not.toHaveBeenCalled();
  });

  it("shows the server's message for a wrong password and replays nothing", async () => {
    post.mockImplementation((_url, _password, options) => {
      options.onError?.({ password: "The provided password is incorrect." });

      return Promise.reject(new Error("422"));
    });
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    refuseWrite();

    await user.type(passwordInput(), "nope");
    await user.click(
      screen.getByRole("button", { name: "Confirm and continue" })
    );

    expect(
      await screen.findByText("The provided password is incorrect.")
    ).toBeInTheDocument();
    expect(visit).not.toHaveBeenCalled();
    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("treats a followed redirect (200) as not confirmed", async () => {
    post.mockImplementation((_url, _password, options) => {
      options.onSuccess?.("<html>", { status: 200 });

      return Promise.resolve();
    });
    const user = userEvent.setup();
    render(<PasswordConfirmDialog />);
    refuseWrite();

    await user.type(passwordInput(), "secret-pass");
    await user.click(
      screen.getByRole("button", { name: "Confirm and continue" })
    );

    expect(
      await screen.findByText("The password could not be confirmed. Try again.")
    ).toBeInTheDocument();
    expect(visit).not.toHaveBeenCalled();
  });
});
