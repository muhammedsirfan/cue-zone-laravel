import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { englishTranslations } from "@/test/translations";

const props = vi.hoisted(() => ({
  current: {} as Record<string, unknown>,
}));

vi.mock("@inertiajs/react", () => ({
  usePage: () => ({ props: props.current }),
}));

const { LanguageField } = await import("../language-field");

const shared = (locales: string[], userLocale: string | null) => ({
  auth: { user: { locale: userLocale } },
  locale: "en",
  locales,
  translations: englishTranslations,
});

const posted = (container: HTMLElement) =>
  container.querySelector<HTMLInputElement>('input[name="locale"]')?.value;

describe("LanguageField", () => {
  it("posts the user's own choice", () => {
    props.current = shared(["en", "ar"], "ar");
    const { container } = render(<LanguageField />);

    expect(screen.getByText("Language")).toBeTruthy();
    expect(posted(container)).toBe("ar");
  });

  it("posts nothing for a user who never chose, so a name-only save does not pin one", () => {
    props.current = shared(["en", "ar"], null);
    const { container } = render(<LanguageField />);

    expect(posted(container)).toBe("");
    expect(screen.getByText("Default")).toBeTruthy();
  });

  it("renders nothing when only one language is listed", () => {
    props.current = shared(["en"], null);
    const { container } = render(<LanguageField />);

    expect(container.innerHTML).toBe("");
  });

  it("copes with an underscore locale such as pt_BR", () => {
    props.current = shared(["en", "pt_BR"], "pt_BR");
    const { container } = render(<LanguageField />);

    expect(posted(container)).toBe("pt_BR");
  });

  it("falls back to the code when the runtime does not know the language", () => {
    props.current = shared(["en", "zz-invalid-tag-"], "zz-invalid-tag-");
    const { container } = render(<LanguageField />);

    expect(posted(container)).toBe("zz-invalid-tag-");
  });

  it("shows a validation error", () => {
    props.current = shared(["en", "ar"], null);
    render(<LanguageField error="The selected locale is invalid." />);

    expect(screen.getByText("The selected locale is invalid.")).toBeTruthy();
  });
});
