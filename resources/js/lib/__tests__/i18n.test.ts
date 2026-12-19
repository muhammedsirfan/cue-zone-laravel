import { renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it, vi } from "vitest";
import type { Translations } from "../i18n";

const page = vi.hoisted(() => ({ props: {} as Record<string, unknown> }));

vi.mock("@inertiajs/react", () => ({ usePage: () => page }));

const { translate, useT } = await import("../i18n");

const translations: Translations = {
  shell: {
    greet: "Hi :name, you have :count new :item",
    literal: "Price: :price",
    names: ":names invited :name",
    search: "Search",
  },
};

beforeEach(() => {
  page.props = { translations };
});

describe("translate", () => {
  it("resolves a nested dot path", () => {
    expect(translate(translations, "shell.search")).toBe("Search");
  });

  it("returns the key when the path is missing", () => {
    expect(translate(translations, "shell.missing")).toBe("shell.missing");
    expect(translate(translations, "nope.search")).toBe("nope.search");
  });

  it("returns the key when the node is not a string", () => {
    expect(translate(translations, "shell")).toBe("shell");
  });

  it("replaces :name placeholders, numbers included", () => {
    expect(
      translate(translations, "shell.greet", {
        count: 2,
        item: "message",
        name: "Ana",
      })
    ).toBe("Hi Ana, you have 2 new message");
  });

  it("fills the longest placeholder name first", () => {
    expect(
      translate(translations, "shell.names", { name: "Ana", names: "Bo, Cy" })
    ).toBe("Bo, Cy invited Ana");
  });

  it("inserts values literally, never as String.replace patterns", () => {
    expect(
      translate(translations, "shell.literal", { price: "$& and $1" })
    ).toBe("Price: $& and $1");
  });
});

describe("useT", () => {
  it("translates from the shared page props", () => {
    const { result } = renderHook(() => useT());

    expect(result.current("shell.search")).toBe("Search");
  });

  it("passes replacements through", () => {
    const { result } = renderHook(() => useT());

    expect(
      result.current("shell.names", { name: "Ana", names: "Bo, Cy" })
    ).toBe("Bo, Cy invited Ana");
  });

  it("returns the key when the page shares no translations", () => {
    page.props = {};

    const { result } = renderHook(() => useT());

    expect(result.current("shell.search")).toBe("shell.search");
  });
});
