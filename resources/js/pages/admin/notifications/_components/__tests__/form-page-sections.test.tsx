import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import {
  FormDataProbe,
  SeedButton,
  TestForm,
} from "@/components/x/form/__tests__/test-harness";
import { useXField } from "@/components/x/form/use-x-field";
import { formatDateTime } from "@/lib/datetime";
import {
  AudienceCards,
  CategoryCards,
  ChannelPicker,
  type ComposerOptions,
  campaignSummary,
  categoryName,
  channelName,
  offeredCategories,
  offeredChannels,
  PushAdvanced,
} from "../form-page";

const translate = (key: string, values?: Record<string, unknown>) =>
  values === undefined ? key : `${key} ${JSON.stringify(values)}`;

// Echoing the key is what a missing translation looks like, so a "present"
// category description is given a distinct value.
const translations = vi.hoisted(() => ({}) as Record<string, string>);

const mockT = vi.hoisted(
  () => (key: string, values?: Record<string, unknown>) => {
    if (key in translations) {
      return translations[key];
    }

    if (
      key.startsWith("ui.campaigns.category_cards.") &&
      !key.endsWith(".service")
    ) {
      return `desc:${key}`;
    }

    return values === undefined ? key : `${key} ${JSON.stringify(values)}`;
  }
);

vi.mock("@/lib/i18n", () => ({ t: mockT, useT: () => mockT }));

const option = (value: string) => ({ label: value, value });

const options = {
  appVersions: [],
  audiences: ["filters", "users", "devices", "topic"].map(option),
  categories: ["security", "account", "marketing"].map((value) => ({
    channels: ["fcm", "mail", "database"],
    label: value,
    optOutable: value !== "security",
    topicable: value !== "security",
    value,
  })),
  channels: ["fcm", "mail", "database"].map(option),
  locales: [],
  platforms: [],
  roles: [],
} as ComposerOptions;

describe("campaignSummary", () => {
  const base = {
    categoryLabel: "Marketing",
    channelLabels: ["Push", "Email"],
    reach: 124,
    schedule: false,
    scheduledAt: null,
  };
  const SEP = " ui.campaigns.summary_separator ";

  it("joins reach, channels, category and Now with the translated separator", () => {
    expect(campaignSummary(base, translate, "en")).toBe(
      [
        'ui.campaigns.summary_reach.other {"count":124}',
        "Push and Email",
        "Marketing",
        "ui.campaigns.summary_now",
      ].join(SEP)
    );
  });

  it("uses the plural form of the locale for the reach", () => {
    const reach = (count: number, locale: string) =>
      campaignSummary({ ...base, reach: count }, translate, locale).split(
        SEP
      )[0];

    expect(reach(1, "en")).toBe('ui.campaigns.summary_reach.one {"count":1}');
    expect(reach(0, "ar")).toBe('ui.campaigns.summary_reach.zero {"count":0}');
    expect(reach(2, "ar")).toBe('ui.campaigns.summary_reach.two {"count":2}');
    expect(reach(5, "ar")).toBe('ui.campaigns.summary_reach.few {"count":5}');
    expect(reach(15, "ar")).toBe(
      'ui.campaigns.summary_reach.many {"count":15}'
    );
    expect(reach(100, "ar")).toBe(
      'ui.campaigns.summary_reach.other {"count":100}'
    );
  });

  it("falls back to the other form when a locale lacks the plural key", () => {
    const missing = (key: string, values?: Record<string, unknown>) =>
      key.endsWith(".few") ? key : translate(key, values);

    expect(
      campaignSummary({ ...base, reach: 5 }, missing, "ar").split(SEP)[0]
    ).toBe('ui.campaigns.summary_reach.other {"count":5}');
  });

  it("omits the reach when it is unknown and shows the schedule", () => {
    expect(
      campaignSummary(
        {
          ...base,
          reach: null,
          schedule: true,
          scheduledAt: "2026-10-30 09:00:00",
        },
        translate,
        "en"
      )
    ).toBe(
      [
        "Push and Email",
        "Marketing",
        formatDateTime("2026-10-30 09:00:00"),
      ].join(SEP)
    );
  });

  it("says the time is still to be chosen when scheduling has no date yet", () => {
    expect(
      campaignSummary({ ...base, reach: null, schedule: true }, translate, "en")
    ).toBe(
      ["Push and Email", "Marketing", "ui.campaigns.summary_scheduled"].join(
        SEP
      )
    );
  });
});

describe("channelName", () => {
  const arabic = (key: string) =>
    key === "ui.campaigns.channel_names.fcm" ? "إشعار فوري" : key;

  it("translates the channel name instead of echoing the server's English label", () => {
    expect(channelName("fcm", options, arabic)).toBe("إشعار فوري");
  });

  it("falls back to the server label, then the value, when a key is missing", () => {
    expect(channelName("mail", options, arabic)).toBe("mail");
    expect(channelName("sms", options, arabic)).toBe("sms");
  });
});

describe("categoryName", () => {
  const arabic = (key: string) =>
    key === "ui.campaigns.category_names.marketing" ? "التسويق" : key;

  it("translates the category, falling back to the server label", () => {
    expect(categoryName("marketing", options, arabic)).toBe("التسويق");
    expect(categoryName("account", options, arabic)).toBe("account");
    expect(categoryName("nope", options, arabic)).toBeNull();
  });
});

describe("customer topic audience", () => {
  it("offers push only", () => {
    const channels = offeredChannels("customer_topic", {
      ...options,
      channels: ["fcm", "mail", "database", "sms"].map(option),
    }).map((channel) => channel.value);

    expect(channels).toEqual(["fcm"]);
  });

  it("offers only topicable categories, and not Account", () => {
    expect(
      offeredCategories("customer_topic", options).map((c) => c.value)
    ).toEqual(["marketing"]);
    expect(offeredCategories("topic", options).map((c) => c.value)).toEqual([
      "account",
      "marketing",
    ]);
  });
});

describe("AudienceCards", () => {
  it("keeps the advanced audiences behind More options", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ audience: "filters" }}>
        <AudienceCards options={options} />
      </TestForm>
    );

    expect(screen.getAllByRole("radio")).toHaveLength(1);
    expect(
      screen.queryByRole("radio", { name: /audience_cards.users/u })
    ).not.toBeInTheDocument();

    await user.click(
      screen.getByRole("button", { name: "ui.campaigns.more_options" })
    );

    expect(screen.getAllByRole("radio")).toHaveLength(4);
  });

  it.each(["users", "devices", "topic"])(
    "starts open when the %s audience is already chosen",
    (audience) => {
      render(
        <TestForm initialData={{ audience }}>
          <AudienceCards options={options} />
        </TestForm>
      );

      expect(
        screen.getByRole("radio", {
          name: new RegExp(`audience_cards.${audience}`, "u"),
        })
      ).toBeChecked();
      expect(screen.getAllByRole("radio")).toHaveLength(4);
    }
  );

  it("sets the audience value from a card", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ audience: "filters" }}>
        <AudienceCards options={options} />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(
      screen.getByRole("button", { name: "ui.campaigns.more_options" })
    );
    await user.click(
      screen.getByRole("radio", { name: /audience_cards.devices/u })
    );

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"audience":"devices"'
    );
  });
});

describe("CategoryCards", () => {
  it("shows a card for each category", () => {
    render(
      <TestForm initialData={{ audience: "filters", category: "marketing" }}>
        <CategoryCards options={options} />
      </TestForm>
    );

    expect(screen.getAllByRole("radio")).toHaveLength(3);
    expect(screen.getByRole("radio", { name: /marketing/u })).toBeChecked();
  });

  it("drops Security from a topic and corrects a chosen Security", () => {
    render(
      <TestForm initialData={{ audience: "topic", category: "security" }}>
        <CategoryCards options={options} />
        <FormDataProbe />
      </TestForm>
    );

    expect(screen.getAllByRole("radio")).toHaveLength(2);
    expect(
      screen.queryByRole("radio", { name: /security/u })
    ).not.toBeInTheDocument();
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"category":"marketing"'
    );
  });

  it("leaves a valid category alone when the audience changes", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={{ audience: "filters", category: "account" }}>
        <CategoryCards options={options} />
        <AudienceSwitcher />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: "topic" }));

    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"category":"account"'
    );
  });
});

describe("translated labels", () => {
  afterEach(() => {
    for (const key of Object.keys(translations)) {
      delete translations[key];
    }
  });

  it("shows the translated channel and category names instead of the server's labels", () => {
    translations["ui.campaigns.channel_names.fcm"] = "إشعار فوري";
    translations["ui.campaigns.category_names.marketing"] = "التسويق";

    render(
      <TestForm initialData={{ audience: "filters", category: "marketing" }}>
        <ChannelPicker options={options} />
        <CategoryCards options={options} />
      </TestForm>
    );

    expect(
      screen.getByRole("checkbox", { name: /إشعار فوري/u })
    ).toBeInTheDocument();
    expect(screen.getByRole("radio", { name: /التسويق/u })).toBeInTheDocument();
  });
});

describe("CategoryCards descriptions", () => {
  it("shows no raw key for a category without a description", () => {
    render(
      <TestForm initialData={{ audience: "filters", category: "marketing" }}>
        <CategoryCards
          options={{
            ...options,
            categories: [
              ...options.categories,
              {
                channels: ["fcm", "database"],
                label: "service",
                optOutable: true,
                topicable: false,
                value: "service",
              },
            ],
          }}
        />
      </TestForm>
    );

    expect(screen.getByRole("radio", { name: /service/u })).toBeInTheDocument();
    expect(
      screen.queryByText("ui.campaigns.category_cards.service")
    ).not.toBeInTheDocument();
    expect(
      screen.getByText("desc:ui.campaigns.category_cards.marketing")
    ).toBeInTheDocument();
  });
});

describe("choice groups", () => {
  it("references the error from the radio group", () => {
    render(
      <TestForm
        errors={{ category: "Pick a category" }}
        initialData={{ audience: "filters", category: "marketing" }}
      >
        <CategoryCards options={options} />
      </TestForm>
    );

    const group = screen.getByRole("radiogroup", {
      name: "ui.campaigns.category",
    });

    expect(group).toHaveAccessibleDescription("Pick a category");
    expect(group).toHaveAttribute("aria-invalid", "true");
    expect(group).toHaveAttribute("aria-required", "true");
  });
});

describe("PushAdvanced", () => {
  const content = (fcm: Record<string, unknown>) => ({
    content: { fcm: { data: [], image: null, sound: true, ...fcm } },
  });

  it("starts closed when nothing advanced is set", () => {
    render(
      <TestForm initialData={content({})}>
        <PushAdvanced />
      </TestForm>
    );

    expect(
      screen.getByRole("button", { name: "ui.campaigns.advanced" })
    ).toHaveAttribute("aria-expanded", "false");
  });

  it("keeps the hidden advanced values in the submitted data", () => {
    render(
      <TestForm
        initialData={content({
          data: [{ key: "a", value: "b" }],
          sound: false,
        })}
      >
        <PushAdvanced />
        <FormDataProbe />
      </TestForm>
    );

    expect(screen.getByTestId("form-data")).toHaveTextContent('"sound":false');
    expect(screen.getByTestId("form-data")).toHaveTextContent('"key":"a"');
  });

  it("opens when a draft restored after mount holds an advanced value", async () => {
    const user = userEvent.setup();

    render(
      <TestForm initialData={content({})}>
        <PushAdvanced />
        <SeedButton values={content({ data: [{ key: "a", value: "b" }] })} />
      </TestForm>
    );

    await user.click(screen.getByRole("button", { name: "Seed" }));

    expect(
      screen.getByRole("button", { name: "ui.campaigns.advanced" })
    ).toHaveAttribute("aria-expanded", "true");
  });

  it("opens at mount when custom data has a row", () => {
    render(
      <TestForm initialData={content({ data: [{ key: "a", value: "b" }] })}>
        <PushAdvanced />
      </TestForm>
    );

    expect(
      screen.getByRole("button", { name: "ui.campaigns.advanced" })
    ).toHaveAttribute("aria-expanded", "true");
  });
});

const AUDIENCES = ["topic", "filters", "devices"];

/** Changes only the audience, leaving channels as they are. */
function AudienceSwitcher() {
  const { setValue: setAudience } = useXField<string>("audience");

  return AUDIENCES.map((audience) => (
    <button key={audience} onClick={() => setAudience(audience)} type="button">
      {audience}
    </button>
  ));
}

describe("ChannelPicker", () => {
  it("lets the operator untick every channel", async () => {
    const user = userEvent.setup();

    render(
      <TestForm
        initialData={{
          audience: "filters",
          category: "marketing",
          channels: ["fcm"],
        }}
      >
        <ChannelPicker options={options} />
        <FormDataProbe />
      </TestForm>
    );

    await user.click(screen.getByRole("checkbox", { name: "fcm" }));

    expect(screen.getByTestId("form-data")).toHaveTextContent('"channels":[]');
  });

  it("explains why in-app is disabled for a topic in the checkbox description", () => {
    render(
      <TestForm
        initialData={{
          audience: "topic",
          category: "marketing",
          channels: ["fcm"],
        }}
      >
        <ChannelPicker options={options} />
      </TestForm>
    );

    const inApp = screen.getByRole("checkbox", { name: "database" });

    expect(inApp).toHaveAttribute("aria-disabled", "true");
    expect(inApp).toHaveAccessibleDescription(
      "ui.campaigns.channel_topic_no_in_app"
    );
    expect(
      screen.getByRole("checkbox", { name: "fcm" })
    ).not.toHaveAccessibleDescription();
  });

  it("disables email for the Service category and says why", () => {
    render(
      <TestForm
        initialData={{
          audience: "filters",
          category: "service",
          channels: ["fcm", "mail"],
        }}
      >
        <ChannelPicker
          options={{
            ...options,
            categories: [
              ...options.categories,
              {
                channels: ["fcm", "database"],
                label: "service",
                optOutable: true,
                topicable: false,
                value: "service",
              },
            ],
          }}
        />
        <FormDataProbe />
      </TestForm>
    );

    const mail = screen.getByRole("checkbox", { name: "mail" });

    expect(mail).toHaveAttribute("aria-disabled", "true");
    expect(mail).toHaveAccessibleDescription(
      "ui.campaigns.channel_category_no_channel"
    );
    expect(screen.getByTestId("form-data")).toHaveTextContent(
      '"channels":["fcm"]'
    );
  });

  it("references a channels error from the fieldset", () => {
    render(
      <TestForm
        errors={{ channels: "Choose at least one channel" }}
        initialData={{
          audience: "filters",
          category: "marketing",
          channels: [],
        }}
      >
        <ChannelPicker options={options} />
      </TestForm>
    );

    const group = screen.getByRole("group", { name: "ui.campaigns.channels" });

    expect(group).toHaveAccessibleDescription("Choose at least one channel");
  });

  describe("in-app default", () => {
    const channelsOf = () =>
      JSON.parse(screen.getByTestId("form-data").textContent ?? "{}").channels;

    const renderPicker = (initial: Record<string, unknown>) =>
      render(
        <TestForm
          initialData={{
            audience: "filters",
            category: "marketing",
            channels: ["fcm", "database"],
            ...initial,
          }}
        >
          <ChannelPicker options={options} />
          <AudienceSwitcher />
          <FormDataProbe />
        </TestForm>
      );

    const switchTo = (
      user: ReturnType<typeof userEvent.setup>,
      audience: string
    ) => user.click(screen.getByRole("button", { name: audience }));

    it("drops in-app on a topic and brings it back", async () => {
      const user = userEvent.setup();

      renderPicker({});

      await switchTo(user, "topic");
      expect(channelsOf()).toEqual(["fcm"]);

      await switchTo(user, "filters");
      expect(channelsOf()).toEqual(["fcm", "database"]);
    });

    it("keeps in-app unticked across audience changes once the operator unticks it", async () => {
      const user = userEvent.setup();

      renderPicker({});

      await user.click(screen.getByRole("checkbox", { name: "database" }));
      await switchTo(user, "topic");
      await switchTo(user, "filters");

      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("does not pre-tick in-app on Devices and drops an automatic tick", async () => {
      const user = userEvent.setup();

      renderPicker({});

      await switchTo(user, "devices");
      expect(channelsOf()).toEqual(["fcm"]);

      await switchTo(user, "filters");
      expect(channelsOf()).toEqual(["fcm", "database"]);
    });

    it("keeps an in-app tick the operator made on Devices", async () => {
      const user = userEvent.setup();

      renderPicker({ audience: "devices", channels: ["fcm"] });

      await user.click(screen.getByRole("checkbox", { name: "database" }));
      await switchTo(user, "filters");
      await switchTo(user, "devices");

      expect(channelsOf()).toEqual(["fcm", "database"]);
    });

    it("keeps a saved Devices in-app tick as the operator's", async () => {
      const user = userEvent.setup();

      renderPicker({ audience: "devices", channels: ["fcm", "database"] });

      await switchTo(user, "filters");
      await switchTo(user, "devices");

      expect(channelsOf()).toEqual(["fcm", "database"]);
    });

    it("keeps a restored draft's channels as saved", async () => {
      const user = userEvent.setup();

      render(
        <TestForm
          initialData={{
            audience: "filters",
            category: "marketing",
            channels: ["fcm", "database"],
          }}
        >
          <ChannelPicker options={options} />
          <SeedButton
            values={{
              audience: "topic",
              category: "marketing",
              channels: ["fcm"],
            }}
          />
          <AudienceSwitcher />
          <FormDataProbe />
        </TestForm>
      );

      await user.click(screen.getByRole("button", { name: "Seed" }));
      expect(channelsOf()).toEqual(["fcm"]);

      await switchTo(user, "filters");
      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("keeps an untick from a same-audience draft restore across a later switch", async () => {
      const user = userEvent.setup();

      render(
        <TestForm
          initialData={{
            audience: "filters",
            category: "marketing",
            channels: ["fcm", "database"],
          }}
        >
          <ChannelPicker options={options} />
          <SeedButton
            values={{
              audience: "filters",
              category: "marketing",
              channels: ["fcm"],
            }}
          />
          <AudienceSwitcher />
          <FormDataProbe />
        </TestForm>
      );

      await user.click(screen.getByRole("button", { name: "Seed" }));
      await switchTo(user, "topic");
      await switchTo(user, "filters");

      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("treats Reset from Devices like a fresh form", async () => {
      const user = userEvent.setup();

      render(
        <TestForm
          initialData={{
            audience: "devices",
            category: "marketing",
            channels: ["fcm"],
          }}
        >
          <ChannelPicker options={options} />
          <SeedButton
            values={{
              audience: "filters",
              category: "marketing",
              channels: ["fcm", "database"],
            }}
          />
          <AudienceSwitcher />
          <FormDataProbe />
        </TestForm>
      );

      await user.click(screen.getByRole("button", { name: "Seed" }));
      await switchTo(user, "devices");

      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("falls back to push when Devices drops the only pick", async () => {
      const user = userEvent.setup();

      renderPicker({ channels: ["database"] });

      await switchTo(user, "devices");

      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("falls back to push when a topic drops the only pick", async () => {
      const user = userEvent.setup();

      renderPicker({ channels: ["database"] });

      await switchTo(user, "topic");

      expect(channelsOf()).toEqual(["fcm"]);
    });

    it("leaves saved channels alone on mount", () => {
      renderPicker({ audience: "devices", channels: ["fcm", "database"] });

      expect(channelsOf()).toEqual(["fcm", "database"]);
    });
  });
});
