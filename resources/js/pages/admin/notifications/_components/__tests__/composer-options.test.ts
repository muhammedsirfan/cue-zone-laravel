import { describe, expect, it } from "vitest";
import {
  DEFAULT_CHANNELS,
  offeredCategories,
  offeredChannels,
} from "../form-page";

const channel = (value: string) => ({ label: value, value });
const category = (value: string) => ({
  channels:
    value === "service" ? ["fcm", "database"] : ["fcm", "mail", "database"],
  label: value,
  optOutable: value !== "security",
  topicable: !["security", "service"].includes(value),
  value,
});

const options = {
  categories: ["security", "account", "service", "marketing"].map(category),
  channels: ["fcm", "mail", "database", "sms"].map(channel),
};

const values = (list: { value: string }[]) => list.map((item) => item.value);

describe("offeredCategories", () => {
  it("keeps Security and Service off a topic", () => {
    expect(values(offeredCategories("topic", options))).toEqual([
      "account",
      "marketing",
    ]);
  });

  it.each(["filters", "users", "devices"])(
    "offers the %s audience every category",
    (audience) => {
      expect(values(offeredCategories(audience, options))).toEqual([
        "security",
        "account",
        "service",
        "marketing",
      ]);
    }
  );
});

describe("offeredCategories for customers", () => {
  it("keeps Security and Account off a broadcast to every customer", () => {
    expect(values(offeredCategories("customers", options))).toEqual([
      "service",
      "marketing",
    ]);
  });

  it("offers a named list of customers every category", () => {
    expect(values(offeredCategories("customer_list", options))).toEqual([
      "security",
      "account",
      "service",
      "marketing",
    ]);
  });
});

describe("offeredChannels", () => {
  it("drops email for Service, which is push and in-app only", () => {
    expect(values(offeredChannels("filters", options, "service"))).toEqual([
      "fcm",
      "database",
    ]);
  });

  it("offers every channel for a category without limits", () => {
    expect(values(offeredChannels("filters", options, "marketing"))).toEqual([
      "fcm",
      "mail",
      "database",
    ]);
  });

  it("offers a topic push and email, without in-app", () => {
    expect(values(offeredChannels("topic", options))).toEqual(["fcm", "mail"]);
  });

  it.each(["filters", "users", "devices"])(
    "offers the %s audience every channel",
    (audience) => {
      expect(values(offeredChannels(audience, options))).toEqual([
        "fcm",
        "mail",
        "database",
      ]);
    }
  );
});

describe("offeredChannels for text messages", () => {
  it.each(["customers", "customer_list"])(
    "offers the %s audience every channel, SMS included",
    (audience) => {
      expect(values(offeredChannels(audience, options))).toEqual([
        "fcm",
        "mail",
        "database",
        "sms",
      ]);
    }
  );

  it.each(["filters", "users", "devices", "topic"])(
    "never offers SMS to the %s audience",
    (audience) => {
      expect(values(offeredChannels(audience, options))).not.toContain("sms");
    }
  );
});

describe("DEFAULT_CHANNELS", () => {
  it("starts a new campaign on push and in-app", () => {
    expect(DEFAULT_CHANNELS).toEqual(["fcm", "database"]);
  });
});
