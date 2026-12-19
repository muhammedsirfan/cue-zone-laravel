import { fireEvent, render, screen, within } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    Head: () => null,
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
    router: { on: () => () => undefined, visit: vi.fn() },
    usePage: () => ({
      component: "settings/password",
      props: {
        auth: { panel: "admin" },
        privacyNotice: null,
        translations: englishTranslations,
      },
      url: "/settings/password",
    }),
  };
});

vi.mock("@/hooks/use-ability", () => ({
  useAbility: () => ({ canRead: false }),
}));

const { default: SettingsLayout } = await import("../layout");
const { readTrail, recordVisit, setPageMeta } = await import(
  "@/lib/navigation-trail"
);

const phoneNav = () =>
  screen
    .getAllByRole("navigation", { name: "Settings" })
    .find((candidate) =>
      candidate.className.includes("overflow-x-auto")
    ) as HTMLElement;

afterEach(() => {
  vi.restoreAllMocks();
  Reflect.deleteProperty(HTMLElement.prototype, "scrollIntoView");
});

describe("SettingsLayout", () => {
  it("renders content inside an XPage titled Settings", () => {
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );
    expect(screen.getByRole("banner")).toBeInTheDocument();
    expect(screen.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Settings"
    );
    expect(screen.getByText("content")).toBeInTheDocument();
  });

  it("treats a tab switch as a jump, not a drill-down", () => {
    setPageMeta("/settings/profile", { crumbs: [], title: "Settings" });
    recordVisit("/settings/profile");
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );

    const tab = within(phoneNav()).getByRole("button", { name: "Profile" });
    tab.addEventListener("click", (event) => event.preventDefault());
    fireEvent.click(tab);
    recordVisit("/settings/password");

    expect(readTrail().map((entry) => entry.path)).toEqual([
      "/settings/password",
    ]);
  });

  it("uses a scrollable row on phones with the active item marked", () => {
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );
    const nav = screen
      .getAllByRole("navigation", { name: "Settings" })
      .find((candidate) => candidate.className.includes("overflow-x-auto"));
    expect(nav?.className).toContain("lg:hidden");
    const row = within(nav as HTMLElement);
    expect(row.getByRole("button", { name: "Password" })).toHaveAttribute(
      "aria-current",
      "page"
    );
    expect(row.getByRole("button", { name: "Profile" })).not.toHaveAttribute(
      "aria-current"
    );
  });

  it("keeps the vertical nav hidden below lg", () => {
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );
    const vertical = screen
      .getAllByRole("navigation", { name: "Settings" })
      .find((candidate) => candidate.className.includes("flex-col"));
    expect(vertical?.className).toContain("hidden");
    expect(vertical?.className).toContain("lg:flex");
  });

  it("scrolls sideways only, so a clipped tab is reachable by swiping", () => {
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );

    expect(phoneNav().className).toContain("overflow-x-auto");
    expect(phoneNav().className).toContain("overflow-y-hidden");
    expect(phoneNav().className).not.toContain("flex-wrap");
  });

  it("renders every phone tab as a Button so the touch-size rule reaches it", () => {
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );

    for (const link of within(phoneNav()).getAllByRole("button")) {
      expect(link).toHaveAttribute("data-slot", "button");
    }
  });

  it("fades the edge that still has tabs behind it", () => {
    vi.spyOn(HTMLElement.prototype, "clientWidth", "get").mockReturnValue(300);
    vi.spyOn(HTMLElement.prototype, "scrollWidth", "get").mockReturnValue(500);
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );

    expect(phoneNav().style.maskImage).toContain("transparent");
    expect(phoneNav().style.maskImage).toMatch(/calc\(100% - 1\.5rem\)/u);
    expect(phoneNav().style.maskImage).not.toMatch(/^[^,]*,\s*transparent/u);
  });

  it("shows no fade when every tab fits", () => {
    vi.spyOn(HTMLElement.prototype, "clientWidth", "get").mockReturnValue(500);
    vi.spyOn(HTMLElement.prototype, "scrollWidth", "get").mockReturnValue(500);
    render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );

    expect(phoneNav().style.maskImage).toBeFalsy();
  });

  it("scrolls the active tab into view once per page, not on every render", () => {
    const scrollIntoView = vi.fn();
    HTMLElement.prototype.scrollIntoView = scrollIntoView;
    const { rerender } = render(
      <SettingsLayout>
        <p>content</p>
      </SettingsLayout>
    );
    rerender(
      <SettingsLayout>
        <p>changed</p>
      </SettingsLayout>
    );

    expect(scrollIntoView).toHaveBeenCalledTimes(1);
    expect(scrollIntoView).toHaveBeenCalledWith(
      expect.objectContaining({ inline: "center" })
    );
    expect(scrollIntoView.mock.contexts[0]).toBe(
      within(phoneNav()).getByRole("button", { name: "Password" })
    );
  });
});
