import {
  act,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { CredentialsDialog } from "../credentials-dialog";

const LOGIN_URL = "https://example.test/login";
const EMAIL = "jane@example.test";
const PASSWORD = "Ab3#Kd9$Qp2!";

const writeText = vi.fn();

function renderDialog(onOpenChange = vi.fn()) {
  render(
    <CredentialsDialog
      email={EMAIL}
      loginUrl={LOGIN_URL}
      onOpenChange={onOpenChange}
      open
      password={PASSWORD}
    />
  );

  return onOpenChange;
}

beforeEach(() => {
  writeText.mockReset().mockResolvedValue(undefined);
  Object.defineProperty(navigator, "clipboard", {
    configurable: true,
    value: { writeText },
  });
});

afterEach(() => {
  vi.useRealTimers();
});

describe("CredentialsDialog", () => {
  it("shows the login URL, email and password", () => {
    renderDialog();

    const dialog = screen.getByRole("dialog", { name: "Credentials" });

    expect(within(dialog).getByText(LOGIN_URL)).toBeInTheDocument();
    expect(within(dialog).getByText(EMAIL)).toBeInTheDocument();
    expect(within(dialog).getByText(PASSWORD)).toBeInTheDocument();
  });

  it("copies the credentials and shows Copied for two seconds", async () => {
    vi.useFakeTimers();
    renderDialog();

    fireEvent.click(screen.getByRole("button", { name: "Copy" }));

    await act(async () => {
      await Promise.resolve();
    });

    expect(writeText).toHaveBeenCalledWith(
      `Login: ${LOGIN_URL}\nEmail: ${EMAIL}\nPassword: ${PASSWORD}`
    );
    expect(screen.getByRole("button", { name: "Copied" })).toBeInTheDocument();

    await act(async () => {
      await vi.advanceTimersByTimeAsync(1999);
    });
    expect(screen.getByRole("button", { name: "Copied" })).toBeInTheDocument();

    await act(async () => {
      await vi.advanceTimersByTimeAsync(1);
    });
    expect(screen.getByRole("button", { name: "Copy" })).toBeInTheDocument();
  });

  it("asks the parent to close when dismissed", async () => {
    const user = userEvent.setup();
    const onOpenChange = renderDialog();
    const dialog = screen.getByRole("dialog", { name: "Credentials" });

    await user.click(within(dialog).getByRole("button", { name: "Close" }));

    await waitFor(() => expect(onOpenChange.mock.calls[0]?.[0]).toBe(false));
  });

  it("says the copy failed when the clipboard refuses", async () => {
    writeText.mockRejectedValue(new Error("denied"));
    renderDialog();

    await userEvent.click(screen.getByRole("button", { name: "Copy" }));

    expect(
      await screen.findByRole("button", { name: "Copy failed" })
    ).toBeInTheDocument();
    expect(screen.getByText(PASSWORD)).toBeInTheDocument();
  });
});
