import { render, screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "" });
const toastError = vi.hoisted(() => vi.fn());

vi.mock("@/lib/toast", () => ({ toast: { error: toastError } }));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Head: () => null,
    Link: ({ href, children }: { href: string; children: ReactNode }) => (
      <a href={href}>{children}</a>
    ),
    router: { on: () => () => undefined },
    useForm: () => formMock,
    usePage: () => ({
      props: { auth: { panel: "admin" }, translations: englishTranslations },
      url: "/x",
    }),
  };
});

const { XForm } = await import("../x-form");
const { useXFormSubmit } = await import("../use-x-form");
const { useRegisterXFormFlush } = await import("../use-x-form-flush");

function SendButton() {
  const submit = useXFormSubmit();

  return (
    <button onClick={submit} type="button">
      Send
    </button>
  );
}

function FlushProbe({ onFlush }: { onFlush: () => void }) {
  useRegisterXFormFlush(onFlush);
  return null;
}

beforeEach(() => {
  vi.clearAllMocks();
  formMock.isDirty = false;
  formMock.processing = false;
});

describe("XForm submit shortcut", () => {
  it("submits on Ctrl+S with the default footer", async () => {
    render(
      <XForm action="/products" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );

    await userEvent.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).toHaveBeenCalledOnce();
  });

  it.each([
    ["a replacement footer", <SendButton key="send" />],
    ["no footer", null],
  ])("ignores Ctrl+S with %s", async (_, footer) => {
    render(
      <XForm action="/products" defaultValues={{ name: "" }} footer={footer}>
        <p>fields</p>
      </XForm>
    );

    await userEvent.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).not.toHaveBeenCalled();
  });

  it("lets a replacement footer opt back in", async () => {
    render(
      <XForm
        action="/products"
        defaultValues={{ name: "" }}
        footer={<SendButton />}
        submitShortcut
      >
        <p>fields</p>
      </XForm>
    );

    await userEvent.keyboard("{Control>}s{/Control}");

    expect(formMock.submit).toHaveBeenCalledOnce();
  });

  it("renders no empty sticky footer when the footer is removed", () => {
    const { container } = render(
      <XForm action="/products" defaultValues={{ name: "" }} footer={null}>
        <p>fields</p>
      </XForm>
    );

    expect(container.querySelector('[data-slot="card-footer"]')).toBeNull();
  });
});

describe("useXFormSubmit", () => {
  it("flushes debounced fields before submitting", async () => {
    const onFlush = vi.fn();
    render(
      <XForm
        action="/products"
        defaultValues={{ name: "" }}
        footer={<SendButton />}
      >
        <FlushProbe onFlush={onFlush} />
      </XForm>
    );

    await userEvent.click(screen.getByRole("button", { name: "Send" }));

    expect(onFlush).toHaveBeenCalledOnce();
    expect(formMock.submit).toHaveBeenCalledWith(
      expect.objectContaining({ replace: false })
    );
    expect(onFlush.mock.invocationCallOrder[0]).toBeLessThan(
      formMock.submit.mock.invocationCallOrder[0]
    );
  });

  it("ignores a press while a submit is in flight", async () => {
    formMock.processing = true;
    render(
      <XForm
        action="/products"
        defaultValues={{ name: "" }}
        footer={<SendButton />}
      >
        <p>fields</p>
      </XForm>
    );

    await userEvent.click(screen.getByRole("button", { name: "Send" }));

    expect(formMock.submit).not.toHaveBeenCalled();
  });
});

describe("XForm status", () => {
  it("announces form state through one always-present status region", () => {
    const form = () => (
      <XForm action="/products" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );
    const { rerender } = render(form());
    expect(screen.getByRole("status")).toBeEmptyDOMElement();

    formMock.isDirty = true;
    rerender(form());

    expect(screen.getAllByRole("status")).toHaveLength(1);
    expect(screen.getByRole("status")).toHaveTextContent("Unsaved changes");
  });
});

describe("XForm errors no field shows", () => {
  function failWith(errors: Record<string, string>) {
    formMock.submit.mockImplementationOnce(
      (options: { onError: (sent: Record<string, string>) => void }) =>
        options.onError(errors)
    );
  }

  it("toasts the first error that has no field", async () => {
    failWith({ seo_defaults: "The seo defaults field must be an array." });
    render(
      <XForm action="/settings" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );

    await userEvent.keyboard("{Control>}s{/Control}");

    await waitFor(() =>
      expect(toastError).toHaveBeenCalledWith(
        "Not saved: The seo defaults field must be an array."
      )
    );
  });

  it("leaves an error a field shows to the field", async () => {
    failWith({ name: "The name field is required." });
    render(
      <XForm action="/settings" defaultValues={{ name: "" }}>
        <input aria-invalid="true" name="name" />
        <p>The name field is required.</p>
      </XForm>
    );

    await userEvent.keyboard("{Control>}s{/Control}");
    await new Promise((resolve) => requestAnimationFrame(resolve));

    expect(toastError).not.toHaveBeenCalled();
  });
});
