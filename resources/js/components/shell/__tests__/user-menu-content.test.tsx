import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

const shared = vi.hoisted(() => ({
  translations: {} as Record<string, unknown>,
}));

vi.mock("@inertiajs/react", () => ({
  Link: ({
    href,
    children,
    ...rest
  }: {
    href: string;
    children: React.ReactNode;
  }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
  router: { flushAll: vi.fn() },
  usePage: () => ({
    props: { auth: { roles: [] }, translations: shared.translations },
  }),
}));

const { DropdownMenu, DropdownMenuContent } = await import(
  "@/components/shadcn/ui/dropdown-menu"
);
const { englishTranslations } = await import("@/test/translations");
const { UserMenuContent } = await import("../user-menu-content");

const user = { email: "ada@example.com", id: 1, name: "Ada" } as never;

function renderMenu() {
  render(
    <DropdownMenu open>
      <DropdownMenuContent>
        <UserMenuContent user={user} />
      </DropdownMenuContent>
    </DropdownMenu>
  );
}

describe("UserMenuContent", () => {
  it("shows the English strings", () => {
    shared.translations = englishTranslations;
    renderMenu();

    expect(screen.getByText("Settings")).toBeInTheDocument();
    expect(screen.getByText("Log out")).toBeInTheDocument();
  });

  it("shows the Arabic strings the server shares", () => {
    shared.translations = {
      ui: { shell: { log_out: "تسجيل الخروج", settings: "الإعدادات" } },
    };
    renderMenu();

    expect(screen.getByText("تسجيل الخروج")).toBeInTheDocument();
    expect(screen.getByText("الإعدادات")).toBeInTheDocument();
  });
});
