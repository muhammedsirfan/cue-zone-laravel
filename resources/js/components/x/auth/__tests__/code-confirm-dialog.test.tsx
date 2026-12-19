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
const post = vi.fn<(url: string, options: PostOptions) => Promise<void>>();

vi.mock("@inertiajs/react", () => ({
  router: {
    on: (name: string, listener: Listener) => {
      listeners.set(name, [...(listeners.get(name) ?? []), listener]);

      return () => listeners.delete(name);
    },
    visit: (...args: unknown[]) => visit(...args),
  },
  useHttp: (_method: string, _url: string, initial: { code?: string }) => {
    const [data, setData] = useState({ code: "", ...initial });

    return {
      data,
      post: (url: string, options: PostOptions) => post(url, options),
      processing: false,
      resetAndClearErrors: () => setData({ code: "" }),
      setData: (_key: string, value: string) => setData({ code: value }),
    };
  },
}));

vi.mock("@/lib/toast", () => ({ toast: { info: vi.fn() } }));
vi.mock(
  "@/generated/actions/App/Http/Controllers/Auth/ConfirmablePasswordController",
  () => ({
    default: {
      sendCode: { url: () => "/confirm-password/code" },
      store: { url: () => "/confirm-password" },
    },
  })
);

const { englishTranslations } = await import("@/test/translations");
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
      detail: {
        response: { data: { confirm: true, mode: "code" }, status: 423 },
      },
      preventDefault: vi.fn(),
    });
  });
}

beforeEach(() => {
  listeners.clear();
  visit.mockReset();
  post.mockReset().mockImplementation((_url, options) => {
    options.onSuccess?.(null, { status: 204 });

    return Promise.resolve();
  });
});

describe("PasswordConfirmDialog for a user without a password", () => {
  it("asks for a code, not a password", () => {
    render(<PasswordConfirmDialog translations={englishTranslations} />);
    refuseWrite();

    expect(
      screen.getByRole("dialog", { name: "Confirm it is you" })
    ).toBeInTheDocument();
    expect(screen.queryByLabelText(/^password/iu)).toBeNull();
    expect(
      screen.getByRole("button", { name: "Email me a code" })
    ).toBeEnabled();
    expect(screen.queryByText("Sign-in code")).toBeNull();
  });

  it("mails a code, then confirms with it and repeats the refused write", async () => {
    const user = userEvent.setup();
    render(<PasswordConfirmDialog translations={englishTranslations} />);
    refuseWrite();

    await user.click(screen.getByRole("button", { name: "Email me a code" }));

    await waitFor(() =>
      expect(post).toHaveBeenCalledWith(
        "/confirm-password/code",
        expect.any(Object)
      )
    );
    expect(await screen.findByText("Sign-in code")).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Confirm and continue" })
    ).toBeDisabled();
  });
});
