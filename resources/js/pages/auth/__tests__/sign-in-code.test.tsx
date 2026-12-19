import { render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Form: ({
      children,
    }: {
      children: (state: {
        errors: Record<string, string>;
        processing: boolean;
      }) => ReactNode;
    }) => <form>{children({ errors: {}, processing: false })}</form>,
    Head: () => null,
    Link: ({ children, href }: { children?: ReactNode; href: string }) => (
      <a href={href}>{children}</a>
    ),
    router: { post: vi.fn() },
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock(
  "@/generated/actions/App/Http/Controllers/Auth/SignInCodeController",
  () => ({
    default: {
      resend: { url: () => "/sign-in-code/resend" },
      store: { form: () => ({ action: "/sign-in-code", method: "post" }) },
    },
  })
);
vi.mock("@/generated/routes", () => ({ login: () => "/login" }));

const { default: SignInCode } = await import("../sign-in-code");

describe("SignInCode", () => {
  it("names the masked address the code went to", () => {
    render(<SignInCode email="a***@example.test" />);

    expect(
      screen.getByText(
        "We emailed a code to a***@example.test to finish signing in."
      )
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Verify and continue" })
    ).toBeDisabled();
  });

  it("announces why no code went out", () => {
    render(<SignInCode email="a***@example.test" sendError="Try later." />);

    expect(screen.getByRole("alert")).toHaveTextContent("Try later.");
  });

  it("always offers a new code and a way back", () => {
    render(<SignInCode email="a***@example.test" />);

    expect(
      screen.getByRole("button", { name: "Send a new code" })
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Back to sign in" })
    ).toBeInTheDocument();
  });
});
