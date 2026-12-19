import { describe, expect, it, vi } from "vitest";
import { generatePassword } from "../generate-password";

const LOOK_ALIKES = /[0O1lI]/u;

describe("generatePassword", () => {
  it("generates 16 characters with every class and no look-alikes", () => {
    for (let run = 0; run < 200; run += 1) {
      const password = generatePassword();

      expect(password).toHaveLength(16);
      expect(password).toMatch(/[a-z]/u);
      expect(password).toMatch(/[A-Z]/u);
      expect(password).toMatch(/[0-9]/u);
      expect(password).toMatch(/[^a-zA-Z0-9]/u);
      expect(password).not.toMatch(LOOK_ALIKES);
    }
  });

  it("honours a custom length", () => {
    expect(generatePassword(24)).toHaveLength(24);
  });

  it("draws its randomness from crypto, not Math.random", () => {
    const random = vi.spyOn(Math, "random");

    generatePassword();

    expect(random).not.toHaveBeenCalled();
    random.mockRestore();
  });
});
