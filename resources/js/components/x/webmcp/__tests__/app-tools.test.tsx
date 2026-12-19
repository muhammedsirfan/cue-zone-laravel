import { render } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";

const visit = vi.hoisted(() => vi.fn());

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    router: { visit },
    usePage: () => ({
      props: {
        auth: {
          panel: "admin",
          permissions: ["access.dashboard", "read.users"],
          user: { id: 1 },
        },
        translations: englishTranslations,
      },
    }),
  };
});

const { AppTools } = await import("../app-tools");
const { AbilityProvider } = await import("@/provider/ability");

type RegisteredTool = {
  name: string;
  execute: (
    args: Record<string, unknown>,
    options: { signal: AbortSignal }
  ) => Promise<{ content: { text: string }[]; isError?: boolean }>;
};

const registerTool = vi.fn();

function tool(name: string): RegisteredTool {
  const call = registerTool.mock.calls.find(
    ([definition]) => (definition as RegisteredTool).name === name
  );

  return call?.[0] as RegisteredTool;
}

function run(name: string, args: Record<string, unknown> = {}) {
  return tool(name).execute(args, { signal: new AbortController().signal });
}

describe("AppTools", () => {
  beforeEach(() => {
    vi.stubEnv("VITE_WEBMCP_ENABLED", "true");
    Object.defineProperty(document, "modelContext", {
      configurable: true,
      value: { registerTool },
    });
    render(
      <AbilityProvider>
        <AppTools />
      </AbilityProvider>
    );
  });

  afterEach(() => {
    vi.unstubAllEnvs();
    registerTool.mockReset();
    visit.mockReset();
    Reflect.deleteProperty(document, "modelContext");
  });

  it("lists only the destinations the user may open", async () => {
    const result = await run("app_list_destinations");
    const titles = (
      JSON.parse(result.content[0].text) as { title: string }[]
    ).map((destination) => destination.title);

    expect(titles).toContain("Users");
    expect(titles).toContain("Dashboard");
    expect(titles).not.toContain("Roles and Permissions");
  });

  it("refuses to navigate outside the listed destinations", async () => {
    const result = await run("app_navigate", { url: "/admin/backups" });

    expect(result.isError).toBe(true);
    expect(visit).not.toHaveBeenCalled();
  });
});
