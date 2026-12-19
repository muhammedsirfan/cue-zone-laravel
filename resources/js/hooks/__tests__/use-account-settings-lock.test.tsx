import { renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";

const shared = vi.hoisted(() => ({
  impersonate: null as { active: true; user: string } | null,
}));

vi.mock("@inertiajs/react", async () => {
  const { englishTranslations } = await import("@/test/translations");

  return {
    usePage: () => ({
      props: {
        impersonate: shared.impersonate,
        translations: englishTranslations,
      },
    }),
  };
});

const { useAccountSettingsLock } = await import("../use-account-settings-lock");

beforeEach(() => {
  shared.impersonate = null;
});

describe("useAccountSettingsLock", () => {
  it("is null when the session is not impersonating", () => {
    const { result } = renderHook(() => useAccountSettingsLock());

    expect(result.current).toBeNull();
  });

  it("explains the lock, naming the impersonated user", () => {
    shared.impersonate = { active: true, user: "Jane Doe" };

    const { result } = renderHook(() => useAccountSettingsLock());

    expect(result.current).toBe(
      "You are impersonating Jane Doe, so these settings are read-only."
    );
  });
});
