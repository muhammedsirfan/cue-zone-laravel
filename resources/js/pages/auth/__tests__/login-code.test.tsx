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
  "@/generated/actions/App/Http/Controllers/Auth/CodeSignInController",
  () => {
    const form = () => ({ action: "/login/code", method: "post" });

    return {
      default: {
        create: { url: () => "/login/code?change=1" },
        send: { form },
        verify: { form },
      },
    };
  }
);
vi.mock("@/generated/routes", () => ({ login: () => "/login" }));

const { default: LoginCode } = await import("../login-code");

describe("LoginCode", () => {
  it("asks for the email first", () => {
    render(<LoginCode email={null} />);

    expect(screen.getByLabelText("Email address")).toHaveAttribute(
      "type",
      "email"
    );
    expect(screen.queryByText("Sign-in code")).toBeNull();
    expect(
      screen.getByRole("link", { name: "Use a password instead" })
    ).toHaveAttribute("href", "/login");
  });

  it("asks for the code once one was requested", () => {
    render(<LoginCode email="ann@example.test" />);

    expect(screen.getByText("Sign-in code")).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Sign in" })).toBeDisabled();
    expect(
      screen.getByRole("button", { name: "Send a new code" })
    ).toBeInTheDocument();
    expect(
      screen.getByRole("link", { name: "Use a different email" })
    ).toHaveAttribute("href", "/login/code?change=1");
  });

  it("shows the CAPTCHA only once the server asks for it", () => {
    render(
      <LoginCode
        captcha={{ action: "otp_request", driver: "fake", site_key: null }}
        email={null}
      />
    );

    expect(screen.queryByLabelText("Verification")).toBeNull();

    act(() => formHooks.onError?.({ captcha: "Complete the verification." }));

    expect(screen.getByLabelText("Verification")).toHaveAttribute(
      "name",
      "captcha_token"
    );
  });
});
