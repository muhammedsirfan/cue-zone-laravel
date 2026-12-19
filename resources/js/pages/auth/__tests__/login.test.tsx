import { act, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { describe, expect, it, vi } from "vitest";

const formHooks = vi.hoisted(() => ({
  onError: undefined as ((errors: Record<string, string>) => void) | undefined,
}));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Form: ({
      children,
      onError,
    }: {
      children: (state: {
        errors: Record<string, string>;
        processing: boolean;
      }) => ReactNode;
      onError?: (errors: Record<string, string>) => void;
    }) => {
      formHooks.onError = onError;
      return <form>{children({ errors: {}, processing: false })}</form>;
    },
    Head: () => null,
    Link: ({ children, href }: { children?: ReactNode; href: string }) => (
      <a href={href}>{children}</a>
    ),
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock(
  "@/generated/actions/App/Http/Controllers/Auth/AuthenticatedSessionController",
  () => ({
    default: { store: { form: () => ({ action: "/login", method: "post" }) } },
  })
);
vi.mock(
  "@/generated/actions/App/Http/Controllers/Auth/CodeSignInController",
  () => ({ default: { create: () => "/login/code" } })
);
vi.mock("@/generated/routes/password", () => ({
  request: () => "/forgot-password",
}));

const { default: Login } = await import("../login");

describe("Login", () => {
  it("shows no CAPTCHA before the server asks for one", () => {
    render(
      <Login
        captcha={{ action: "staff_login", driver: "fake", site_key: null }}
      />
    );

    expect(screen.queryByLabelText("Verification")).toBeNull();
  });

  it("shows the CAPTCHA once the server asks, and keeps it", () => {
    render(
      <Login
        captcha={{ action: "staff_login", driver: "fake", site_key: null }}
      />
    );

    act(() => formHooks.onError?.({ captcha: "Complete the verification." }));

    expect(screen.getByLabelText("Verification")).toHaveAttribute(
      "name",
      "captcha_token"
    );

    act(() =>
      formHooks.onError?.({ email: "These credentials do not match." })
    );

    expect(screen.getByLabelText("Verification")).toBeInTheDocument();
  });

  it("never shows a CAPTCHA when the server sends no settings", () => {
    render(<Login />);

    act(() => formHooks.onError?.({ captcha: "Complete the verification." }));

    expect(screen.queryByLabelText("Verification")).toBeNull();
  });

  it("offers the emailed code only when a panel signs in with one", () => {
    const { rerender } = render(<Login />);

    expect(screen.queryByText("Email me a sign-in code instead")).toBeNull();

    rerender(<Login codeSignIn />);

    expect(
      screen.getByRole("link", { name: "Email me a sign-in code instead" })
    ).toHaveAttribute("href", "/login/code");
  });

  it("keeps the email field autofocused", () => {
    render(<Login />);

    expect(screen.getByLabelText("Email address")).toHaveFocus();
  });
});
