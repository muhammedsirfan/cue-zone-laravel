import { describe, expect, it } from "vitest";
import { getByPath, setByPath } from "../use-x-field";

describe("getByPath", () => {
  it("reads a top-level key", () => {
    expect(getByPath({ name: "Ada" }, "name")).toBe("Ada");
  });

  it("reads through arrays and nested objects", () => {
    const data = { bottles: [{ name: "First" }, { name: "Second" }] };

    expect(getByPath(data, "bottles.1.name")).toBe("Second");
  });

  it("returns undefined instead of throwing on a missing branch", () => {
    expect(getByPath({ bottles: [] }, "bottles.3.name")).toBeUndefined();
    expect(getByPath({}, "a.b.c")).toBeUndefined();
  });
});

describe("setByPath", () => {
  it("writes a top-level key without mutating the source", () => {
    const source = { name: "Ada" };
    const next = setByPath(source, "name", "Grace");

    expect(next).toEqual({ name: "Grace" });
    expect(source.name).toBe("Ada");
  });

  it("clones every level it walks through", () => {
    const source = { bottles: [{ name: "First" }, { name: "Second" }] };
    const next = setByPath(source, "bottles.0.name", "Changed");

    expect(next.bottles[0].name).toBe("Changed");
    // Untouched siblings keep their identity; touched ancestors do not.
    expect(source.bottles[0].name).toBe("First");
    expect(next.bottles).not.toBe(source.bottles);
    expect(next.bottles[1]).toBe(source.bottles[1]);
  });

  it("creates an array when the next segment is numeric", () => {
    const next = setByPath({}, "bottles.0.name", "First");

    expect(next).toEqual({ bottles: [{ name: "First" }] });
    expect(Array.isArray((next as { bottles: unknown[] }).bottles)).toBe(true);
  });

  it("creates an object when the next segment is not numeric", () => {
    expect(setByPath({}, "address.city", "Lagos")).toEqual({
      address: { city: "Lagos" },
    });
  });
});
