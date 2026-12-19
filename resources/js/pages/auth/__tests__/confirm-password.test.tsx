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
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

vi.mock(
  "@/generated/actions/App/Http/Controllers/Auth/ConfirmablePasswordController",
  () => {
    const form = () => ({ action: "/confirm-password", method: "post" });

    return { default: { sendCode: { form }, store: { form } } };
  }
);

const { default: ConfirmPassword } = await import("../confirm-password");

describe("ConfirmPassword", () => {
  it("asks for the password by default", () => {
    render(<ConfirmPassword />);

    expect(screen.getByPlaceholderText("Password")).toBeInTheDocument();
  });

  it("offers to mail a code to a user without a password", () => {
    render(<ConfirmPassword email="a***@example.test" mode="code" />);

    expect(screen.queryByPlaceholderText("Password")).toBeNull();
    expect(
      screen.getByText(/We will email a code to a\*\*\*@example\.test/u)
    ).toBeInTheDocument();
    expect(
      screen.getByRole("button", { name: "Email me a code" })
    ).toBeInTheDocument();
  });
});
