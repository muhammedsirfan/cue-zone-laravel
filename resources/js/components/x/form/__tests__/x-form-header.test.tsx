import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import { createFormMock } from "./test-form";

const formMock = createFormMock({ name: "" });

vi.mock("@inertiajs/react", () => ({
  Head: () => null,
  Link: ({ href, children }: { href: string; children: ReactNode }) => (
    <a href={href}>{children}</a>
  ),
  router: { on: () => () => undefined },
  useForm: () => formMock,
  usePage: () => ({ props: { auth: { panel: "admin" } }, url: "/x" }),
}));

const { XPage } = await import("../../page/x-page");
const { XForm } = await import("../x-form");

beforeEach(() => {
  formMock.isDirty = false;
  formMock.processing = false;
});

describe("XForm in an XPage", () => {
  it("puts Submit and Reset in the page header", async () => {
    render(
      <XPage>
        <XForm
          action="/products"
          defaultValues={{ name: "" }}
          title="Add Product"
        >
          <p>fields</p>
        </XForm>
      </XPage>
    );
    const header = screen.getByRole("banner");
    expect(header).toContainElement(
      await screen.findByRole("button", { name: "Submit" })
    );
    expect(header).toContainElement(
      screen.getByRole("button", { name: "Reset" })
    );
  });

  it("ties the header Submit to the form by id", async () => {
    render(
      <XPage>
        <XForm action="/products" defaultValues={{ name: "" }}>
          <p>fields</p>
        </XForm>
      </XPage>
    );
    const submit = await screen.findByRole("button", { name: "Submit" });
    const form = document.querySelector("form");
    expect(form?.id).toBeTruthy();
    expect(submit).toHaveAttribute("form", form?.id);
  });

  it("lends its title to the header and does not repeat it in the card", async () => {
    render(
      <XPage>
        <XForm
          action="/products"
          defaultValues={{ name: "" }}
          title="Add Product"
        >
          <p>fields</p>
        </XForm>
      </XPage>
    );
    expect(await screen.findByRole("heading", { level: 1 })).toHaveTextContent(
      "Add Product"
    );
    expect(screen.getAllByText("Add Product")).toHaveLength(1);
  });

  it("keeps its title in the card when the page has its own", async () => {
    render(
      <XPage title="Settings">
        <XForm
          action="/settings/backups"
          defaultValues={{ name: "" }}
          title="Backup schedule"
        >
          <p>fields</p>
        </XForm>
      </XPage>
    );
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Settings"
    );
    expect(screen.getByText("Backup schedule")).toBeInTheDocument();
    expect(screen.getByRole("banner")).toContainElement(
      await screen.findByRole("button", { name: "Submit" })
    );
  });

  it("falls back to a sticky footer outside an XPage", () => {
    const { container } = render(
      <XForm action="/products" defaultValues={{ name: "" }}>
        <p>fields</p>
      </XForm>
    );
    const footer = container.querySelector("[data-slot='card-footer']");
    expect(footer?.className).toContain("sticky");
    expect(footer).toContainElement(
      screen.getByRole("button", { name: "Submit" })
    );
  });

  it("orders the buttons with Submit last", () => {
    render(
      <XForm action="/p" defaultValues={{}}>
        <p>f</p>
      </XForm>
    );
    const buttons = screen.getAllByRole("button").map((b) => b.textContent);
    expect(buttons.at(-1)).toBe("Submit");
  });

  it("shows the unsaved indicator only while dirty", () => {
    const { rerender } = render(
      <XForm action="/p" defaultValues={{}}>
        <p>f</p>
      </XForm>
    );
    expect(screen.getByRole("status")).not.toHaveTextContent("Unsaved changes");
    formMock.isDirty = true;
    rerender(
      <XForm action="/p" defaultValues={{}}>
        <p>f</p>
      </XForm>
    );
    expect(screen.getByRole("status")).toHaveTextContent("Unsaved changes");
  });
});
