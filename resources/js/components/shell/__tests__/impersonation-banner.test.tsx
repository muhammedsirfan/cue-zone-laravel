import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router: { post: vi.fn() },
    usePage: () => ({
      props: {
        impersonate: { active: true, impersonator: null, user: "Jane Doe" },
        translations: englishTranslations,
      },
    }),
  };
});

const { ImpersonationBanner } = await import("../impersonation-banner");

describe("ImpersonationBanner", () => {
  it("shows the impersonated user's name in bold inside the translated sentence", () => {
    render(<ImpersonationBanner />);

    const [phone, wide] = screen.getAllByText("Jane Doe");
    expect(phone.tagName).toBe("STRONG");
    expect(phone.parentElement?.textContent).toBe("Viewing as Jane Doe");
    expect(wide.parentElement?.textContent).toBe("Impersonating Jane Doe");
  });

  it("keeps the full sentence in the title for the truncated phone row", () => {
    render(<ImpersonationBanner />);

    expect(screen.getByTitle("Impersonating Jane Doe")).toBeInTheDocument();
  });
});
