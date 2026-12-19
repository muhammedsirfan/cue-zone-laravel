import { render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({ props: { translations: englishTranslations } }),
  };
});

// The script promise is cached per module, so each test loads a fresh copy.
let XCaptcha: typeof import("../x-captcha").XCaptcha;

beforeEach(async () => {
  vi.resetModules();
  ({ XCaptcha } = await import("../x-captcha"));
});

afterEach(() => {
  for (const node of document.head.querySelectorAll("script")) {
    node.remove();
  }
  window.turnstile = undefined;
});

const turnstileScripts = () =>
  document.head.querySelectorAll('script[src*="challenges.cloudflare.com"]');

describe("XCaptcha", () => {
  it("renders a labelled answer input and loads no script for another driver", () => {
    render(<XCaptcha action="staff_login" driver="fake" siteKey={null} />);

    const input = screen.getByLabelText("Verification");
    expect(input).toHaveAttribute("name", "captcha_token");
    expect(turnstileScripts()).toHaveLength(0);
  });

  it("announces the server error against the input", () => {
    render(
      <XCaptcha
        action="staff_login"
        driver="fake"
        error="Complete the verification to continue."
        siteKey={null}
      />
    );

    const input = screen.getByLabelText("Verification");
    expect(input).toHaveAttribute("aria-invalid", "true");
    expect(input).toHaveAccessibleDescription(
      "Complete the verification to continue."
    );
  });

  it("loads the Turnstile script for the turnstile driver and posts the token", async () => {
    let callback: (token: string) => void = () => undefined;
    window.turnstile = {
      remove: vi.fn(),
      render: vi.fn((_el, options) => {
        ({ callback } = options);
        return "w1";
      }),
      reset: vi.fn(),
    };

    const { container } = render(
      <XCaptcha action="staff_login" driver="turnstile" siteKey="site-key" />
    );

    expect(screen.getByRole("group", { name: "Verification" })).toBeVisible();
    const script = turnstileScripts()[0] as HTMLScriptElement;
    expect(script).toBeDefined();
    script.onload?.(new Event("load"));

    await waitFor(() => expect(window.turnstile?.render).toHaveBeenCalled());
    expect(window.turnstile?.render).toHaveBeenCalledWith(
      expect.any(HTMLElement),
      expect.objectContaining({ action: "staff_login", sitekey: "site-key" })
    );

    callback("tok-1");
    await waitFor(() =>
      expect(
        container.querySelector<HTMLInputElement>('input[name="captcha_token"]')
          ?.value
      ).toBe("tok-1")
    );
  });

  it("resets the widget when the reset key changes", async () => {
    window.turnstile = {
      remove: vi.fn(),
      render: vi.fn(() => "w1"),
      reset: vi.fn(),
    };
    const props = {
      action: "staff_login",
      driver: "turnstile",
      siteKey: "site-key",
    };
    const { rerender } = render(<XCaptcha {...props} resetKey={0} />);
    (turnstileScripts()[0] as HTMLScriptElement).onload?.(new Event("load"));
    await waitFor(() => expect(window.turnstile?.render).toHaveBeenCalled());

    rerender(<XCaptcha {...props} resetKey={1} />);

    await waitFor(() =>
      expect(window.turnstile?.reset).toHaveBeenCalledWith("w1")
    );
  });

  it("says so when the script cannot load", async () => {
    window.turnstile = undefined;
    render(
      <XCaptcha action="staff_login" driver="turnstile" siteKey="site-key" />
    );

    (turnstileScripts()[0] as HTMLScriptElement).onerror?.(new Event("error"));

    expect(
      await screen.findByText(/Verification could not load/u)
    ).toBeVisible();
  });
});
