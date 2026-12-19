import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { FormEvent } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock();
const useFormArgs: unknown[] = [];

vi.mock("@inertiajs/react", () => ({
  router: { on: () => () => undefined },
  useForm: (...args: unknown[]) => {
    useFormArgs.length = 0;
    useFormArgs.push(...args);
    return formMock;
  },
  usePage: () => ({ props: {} }),
}));

const { useXFormCore } = await import("../use-x-form-core");
const { useHistoryBlocker, resetHistoryBlocker } = await import(
  "../use-history-blocker"
);

function Harness(props: { action: string; method: "post" | "put" }) {
  const { submit, formRef } = useXFormCore({
    action: props.action,
    defaultValues: {},
    method: props.method,
  });

  return (
    <form onSubmit={submit as (event: FormEvent) => void} ref={formRef}>
      <button type="submit">Save</button>
    </form>
  );
}

beforeEach(() => {
  formMock.processing = false;
  vi.clearAllMocks();
});

describe("useXFormCore", () => {
  it("hands Inertia callbacks that resolve the latest action and method", () => {
    const { rerender } = render(<Harness action="/users" method="post" />);

    const [getMethod, getUrl] = useFormArgs as [() => string, () => string];

    expect(getMethod()).toBe("post");
    expect(getUrl()).toBe("/users");

    rerender(<Harness action="/users/7" method="put" />);

    // Inertia captures these callbacks once on mount, so they must read
    // through to the current props rather than the first render's values.
    // This is what lets one dialog serve create *and* edit without a remount.
    expect(getMethod()).toBe("put");
    expect(getUrl()).toBe("/users/7");
  });

  it("registers the transform once, not on every submit", async () => {
    const user = userEvent.setup();
    const transform = vi.fn((data: Record<string, unknown>) => data);

    function TransformHarness() {
      const { submit, formRef } = useXFormCore({
        action: "/users",
        defaultValues: {},
        method: "post",
        transform,
      });

      return (
        <form onSubmit={submit as (event: FormEvent) => void} ref={formRef}>
          <button type="submit">Save</button>
        </form>
      );
    }

    render(<TransformHarness />);
    expect(formMock.transform).toHaveBeenCalledTimes(1);

    await user.click(screen.getByRole("button", { name: /save/iu }));
    await user.click(screen.getByRole("button", { name: /save/iu }));

    expect(formMock.transform).toHaveBeenCalledTimes(1);
    expect(formMock.submit).toHaveBeenCalledTimes(2);
  });

  it("submits with replace only while a history sentinel is current", async () => {
    const user = userEvent.setup();

    function Armed() {
      useHistoryBlocker(true, () => undefined);
      return <Harness action="/users" method="post" />;
    }

    const first = render(<Harness action="/users" method="post" />);
    await user.click(screen.getByRole("button", { name: /save/iu }));
    expect(formMock.submit.mock.calls[0][0]).toMatchObject({ replace: false });
    first.unmount();

    render(<Armed />);
    await user.click(screen.getByRole("button", { name: /save/iu }));
    expect(formMock.submit.mock.calls[1][0]).toMatchObject({ replace: true });
    resetHistoryBlocker();
  });

  it("applies the transform through the registered callback", () => {
    const transform = (data: Record<string, unknown>) => ({
      ...data,
      renamed: data.original,
    });

    function TransformHarness() {
      const { formRef } = useXFormCore({
        action: "/users",
        defaultValues: {},
        method: "post",
        transform,
      });

      return <form ref={formRef} />;
    }

    render(<TransformHarness />);

    const registered = formMock.transform.mock.calls[0][0] as (
      data: Record<string, unknown>
    ) => Record<string, unknown>;

    // Registered form-wide, so Precognition validates the same shape that the
    // submit sends.
    expect(registered({ original: "value" })).toEqual({
      original: "value",
      renamed: "value",
    });
  });

  it("focuses and reveals the first invalid control when a submit fails", async () => {
    const user = userEvent.setup();
    const scrollIntoView = vi.fn();
    Element.prototype.scrollIntoView = scrollIntoView;

    function ErrorHarness() {
      const { submit, formRef } = useXFormCore({
        action: "/users",
        defaultValues: {},
        method: "post",
      });

      return (
        <form onSubmit={submit as (event: FormEvent) => void} ref={formRef}>
          <input aria-label="name" />
          <input aria-invalid="true" aria-label="email" />
          <button type="submit">Save</button>
        </form>
      );
    }

    render(<ErrorHarness />);
    await user.click(screen.getByRole("button", { name: /save/iu }));

    const options = formMock.submit.mock.calls[0][0] as {
      onError: (errors: Record<string, string>) => void;
    };
    options.onError({ email: "Taken." });

    await vi.waitFor(() => {
      expect(scrollIntoView).toHaveBeenCalled();
      expect(screen.getByLabelText("email")).toHaveFocus();
    });
  });

  it("does not submit while processing", async () => {
    const user = userEvent.setup();
    formMock.processing = true;

    render(<Harness action="/users" method="post" />);
    await user.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).not.toHaveBeenCalled();

    formMock.processing = false;
    await user.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).toHaveBeenCalledOnce();
  });

  it("drops a pending precognitive validate when the submit is sent", async () => {
    const user = userEvent.setup();

    render(<Harness action="/users" method="post" />);
    formMock.setValidationTimeout.mockClear();
    await user.click(screen.getByRole("button", { name: /save/iu }));

    // setValidationTimeout cancels the validator's debounced call, so a validate
    // queued by the last keystroke cannot land after the submit and clear its errors.
    expect(formMock.setValidationTimeout).toHaveBeenCalledWith(1500);
    expect(
      formMock.setValidationTimeout.mock.invocationCallOrder[0]
    ).toBeLessThan(formMock.submit.mock.invocationCallOrder[0]);
  });

  it("does not submit while processing", async () => {
    const user = userEvent.setup();
    formMock.processing = true;

    render(<Harness action="/users" method="post" />);
    await user.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).not.toHaveBeenCalled();

    formMock.processing = false;
    await user.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).toHaveBeenCalledOnce();
  });
});
