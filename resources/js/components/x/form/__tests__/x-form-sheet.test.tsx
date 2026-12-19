import { act, render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { isSentinelCurrent, resetHistoryBlocker } from "../use-history-blocker";
import { installFakeHistory, removeFakeHistory } from "./fake-history";
import { createFormMock } from "./test-form";

const formMock = createFormMock();

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router: { on: () => () => undefined },
    useForm: () => formMock,
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock("@/hooks/use-mobile", () => ({ useIsMobile: () => false }));

const { XFormSheet, useXFormSheet } = await import("../x-form-sheet");

type Row = { uuid?: string; name: string };

function Harness({ row }: { row?: Row }) {
  const { sheet, openSheet } = useXFormSheet<Row>();

  return (
    <>
      <button onClick={() => openSheet(row)} type="button">
        Open
      </button>
      <XFormSheet action="/users" sheet={sheet} title="Edit User">
        <p>fields</p>
      </XFormSheet>
    </>
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  formMock.errors = {};
  formMock.isDirty = false;
});

afterEach(() => {
  resetHistoryBlocker();
  removeFakeHistory();
});

describe("XFormSheet", () => {
  it("makes the opened row the form's defaults, so Reset returns to it", async () => {
    const user = userEvent.setup();
    const row: Row = { name: "Ada", uuid: "u-1" };

    render(<Harness row={row} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(formMock.setDefaults).toHaveBeenCalledWith(row);
    expect(formMock.setData).toHaveBeenCalledWith(row);
  });

  it("drops errors from a previous open", async () => {
    const user = userEvent.setup();
    formMock.errors = { name: "Already taken." };

    render(<Harness row={{ name: "Ada", uuid: "u-1" }} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(formMock.clearErrors).toHaveBeenCalled();
  });

  it("opens with no values for a create form", async () => {
    const user = userEvent.setup();

    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("resets and clears errors together from the footer", async () => {
    const user = userEvent.setup();
    formMock.isDirty = true;

    render(<Harness row={{ name: "Ada" }} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    await user.click(screen.getByRole("button", { name: /reset/iu }));

    expect(formMock.resetAndClearErrors).toHaveBeenCalled();
  });

  it("disables Reset while the form is pristine", async () => {
    const user = userEvent.setup();

    render(<Harness row={{ name: "Ada" }} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(screen.getByRole("button", { name: /reset/iu })).toBeDisabled();
  });

  it("clears the form when openSheet is called with no arguments", async () => {
    const user = userEvent.setup();

    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));

    expect(formMock.reset).toHaveBeenCalled();
    expect(formMock.clearErrors).toHaveBeenCalled();
    expect(formMock.setData).not.toHaveBeenCalled();
  });

  it("asks before closing a dirty sheet", async () => {
    const user = userEvent.setup();
    render(<Harness row={{ name: "Ada", uuid: "u-1" }} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    await user.keyboard("{Escape}");

    expect(screen.getByRole("alertdialog")).toHaveTextContent(
      "Discard changes?"
    );

    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("closes a dirty sheet once Discard is confirmed", async () => {
    const user = userEvent.setup();
    render(<Harness row={{ name: "Ada", uuid: "u-1" }} />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    await user.keyboard("{Escape}");
    await user.click(screen.getByRole("button", { name: "Discard changes" }));

    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("closes a pristine sheet without asking", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    await user.keyboard("{Escape}");

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("closes on browser Back", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    act(() => {
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      );
    });

    expect(screen.queryByRole("dialog")).toBeNull();
  });

  it("asks before closing a dirty sheet on browser Back", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => {
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      );
    });

    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
  });

  it("dismisses the discard prompt with Esc and keeps the sheet open", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    await user.keyboard("{Escape}");
    const prompt = await screen.findByRole("alertdialog");
    await waitFor(() =>
      expect(prompt).toContainElement(document.activeElement as HTMLElement)
    );
    await user.keyboard("{Escape}");

    await waitFor(() => expect(prompt).not.toBeInTheDocument(), {
      timeout: 5000,
    });
    expect(screen.getByRole("dialog")).toBeInTheDocument();
  });

  it("keeps blocking a second Back while the prompt is open", async () => {
    const user = userEvent.setup();
    const inertia = vi.fn();
    window.addEventListener("popstate", inertia);
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => {
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      );
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      );
    });

    expect(inertia).not.toHaveBeenCalled();
    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
    window.removeEventListener("popstate", inertia);
  });

  it("restores the sentinel when Keep editing follows a Back", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => {
      window.dispatchEvent(
        new PopStateEvent("popstate", { state: { page: {} } })
      );
    });
    const push = vi.spyOn(window.history, "pushState");
    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(push).toHaveBeenCalledOnce();
    expect(isSentinelCurrent()).toBe(true);
    push.mockRestore();
  });

  it("does not push again when Keep editing follows Esc", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    await user.keyboard("{Escape}");
    const push = vi.spyOn(window.history, "pushState");
    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(push).not.toHaveBeenCalled();
    expect(isSentinelCurrent()).toBe(true);
    push.mockRestore();
  });

  it("closes after a successful submit without asking, leaving no sentinel", async () => {
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    expect(isSentinelCurrent()).toBe(true);
    await user.click(screen.getByRole("button", { name: "Submit" }));

    expect(formMock.submit).toHaveBeenCalledWith(
      expect.objectContaining({ replace: true })
    );
    const back = vi
      .spyOn(window.history, "back")
      .mockImplementation(() => undefined);
    act(() => formMock.submit.mock.calls.at(-1)?.[0].onSuccess());

    expect(screen.queryByRole("alertdialog")).toBeNull();
    expect(screen.queryByRole("dialog")).toBeNull();
    expect(isSentinelCurrent()).toBe(false);
    expect(back).toHaveBeenCalledOnce();
    back.mockRestore();
  });

  it("stays on the page after a second Back, then Discard", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => window.history.back());
    act(() => window.history.back());

    expect(screen.getByRole("alertdialog")).toBeInTheDocument();
    expect(history.position.index).toBe(1);

    await user.click(screen.getByRole("button", { name: "Discard changes" }));

    expect(screen.queryByRole("dialog")).toBeNull();
    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(history.position.index).toBe(1);
  });

  it("keeps history intact through Back, Back, Keep editing, Back, Discard", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => window.history.back());
    act(() => window.history.back());
    await user.click(screen.getByRole("button", { name: "Keep editing" }));

    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(history.position.index).toBe(2);

    act(() => window.history.back());
    await user.click(screen.getByRole("button", { name: "Discard changes" }));

    expect(screen.queryByRole("dialog")).toBeNull();
    expect(history.pages()).toEqual(["A", "B", "B"]);
    expect(history.position.index).toBe(1);
  });

  it("discards cleanly after a Forward onto the sentinel while the prompt is open", async () => {
    const history = installFakeHistory();
    const user = userEvent.setup();
    render(<Harness />);
    await user.click(screen.getByRole("button", { name: /open/iu }));
    formMock.isDirty = true;
    act(() => window.history.back());
    act(() => window.history.forward());
    await user.click(screen.getByRole("button", { name: "Discard changes" }));

    expect(screen.queryByRole("dialog")).toBeNull();
    expect(history.position.index).toBe(1);
    expect(history.pages()).toEqual(["A", "B", "B"]);
  });
});
