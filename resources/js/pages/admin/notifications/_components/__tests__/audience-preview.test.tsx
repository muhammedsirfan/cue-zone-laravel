import { render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AudiencePreview, type PreviewResponse } from "../audience-preview";

const mockT = vi.hoisted(
  () => (key: string, values?: Record<string, unknown>) => {
    const texts: Record<string, string> = {
      "ui.campaigns.preview.matches.other": ":count مستلم مطابق",
      "ui.campaigns.preview.matches.two": "مستلمان مطابقان",
      "ui.campaigns.preview.matches.zero": "لا مستلمين مطابقين",
      "ui.campaigns.preview.nobody_reachable": "لا أحد",
      "ui.campaigns.preview.uncountable": "لا يمكن معرفة عدد المستلمين",
      "ui.campaigns.preview.working": "جارٍ تحديد الجمهور…",
    };

    return (texts[key] ?? key).replace(":count", String(values?.count ?? ""));
  }
);

vi.mock("@/lib/i18n", () => ({ t: mockT, useT: () => mockT }));

const result: PreviewResponse = {
  channels: { fcm: 3 },
  countable: true,
  users: 3,
};
const options = { channels: [{ label: "Push", value: "fcm" }] };
const filters = {};

const renderPreview = (
  onResult: (result: PreviewResponse | null) => void,
  category = "marketing"
) => (
  <AudiencePreview
    audience="filters"
    body="Hello"
    category={category}
    channels={["fcm"]}
    filters={filters}
    onResult={onResult}
    options={options}
    scheduledAt={null}
    smsBody=""
  />
);

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("AudiencePreview onResult", () => {
  it("clears the reach as soon as the inputs change, then reports the new one", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() => Promise.resolve(Response.json(result)))
    );
    const onResult = vi.fn();
    const { rerender } = render(renderPreview(onResult));

    await waitFor(() => expect(onResult).toHaveBeenLastCalledWith(result), {
      timeout: 2000,
    });

    onResult.mockClear();
    rerender(renderPreview(onResult, "account"));

    expect(onResult).toHaveBeenCalledWith(null);
    expect(onResult).not.toHaveBeenCalledWith(result);

    await waitFor(() => expect(onResult).toHaveBeenLastCalledWith(result), {
      timeout: 2000,
    });
  });

  it("reports nothing when the request fails", async () => {
    const fetchMock = vi.fn(() => Promise.reject(new Error("offline")));

    vi.stubGlobal("fetch", fetchMock);
    const onResult = vi.fn();

    render(renderPreview(onResult));

    await waitFor(() => expect(fetchMock).toHaveBeenCalled(), {
      timeout: 2000,
    });
    await waitFor(() => expect(onResult).toHaveBeenLastCalledWith(null));
    expect(onResult).not.toHaveBeenCalledWith(result);
  });

  it("reports nothing when the server answers an error", async () => {
    const fetchMock = vi.fn(() =>
      Promise.resolve(new Response("{}", { status: 500 }))
    );

    vi.stubGlobal("fetch", fetchMock);
    const onResult = vi.fn();

    render(renderPreview(onResult));

    await waitFor(() => expect(fetchMock).toHaveBeenCalled(), {
      timeout: 2000,
    });
    await waitFor(() => expect(onResult).toHaveBeenLastCalledWith(null));
  });
});

describe("AudiencePreview text", () => {
  it("shows the translated count and channel name", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() => Promise.resolve(Response.json(result)))
    );

    render(
      <AudiencePreview
        audience="filters"
        body="Hello"
        category="marketing"
        channels={["fcm"]}
        filters={filters}
        onResult={vi.fn()}
        options={{ channels: [{ label: "إشعار فوري", value: "fcm" }] }}
        scheduledAt={null}
        smsBody=""
      />
    );

    expect(
      await screen.findByText(/3 مستلم مطابق/u, undefined, { timeout: 2000 })
    ).toBeInTheDocument();
    expect(screen.getByText(/إشعار فوري/u)).toBeInTheDocument();
  });

  const renderArabic = (channels: string[] = ["fcm"]) =>
    render(
      <AudiencePreview
        audience="filters"
        body="Hello"
        category="marketing"
        channels={channels}
        filters={filters}
        onResult={vi.fn()}
        options={{ channels: [{ label: "إشعار فوري", value: "fcm" }] }}
        scheduledAt={null}
        smsBody=""
      />
    );

  it("shows the Arabic working text while the request is pending", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() => new Promise<Response>(() => undefined))
    );

    renderArabic();

    expect(
      await screen.findByText("جارٍ تحديد الجمهور…", undefined, {
        timeout: 2000,
      })
    ).toBeInTheDocument();
  });

  it("shows the Arabic uncountable text for a topic audience", async () => {
    vi.stubGlobal(
      "fetch",
      vi.fn(() =>
        Promise.resolve(
          Response.json({ channels: {}, countable: false, users: null })
        )
      )
    );

    renderArabic();

    expect(
      await screen.findByText("لا يمكن معرفة عدد المستلمين", undefined, {
        timeout: 2000,
      })
    ).toBeInTheDocument();
  });

  it("uses the Arabic plural forms for the match count", async () => {
    document.documentElement.lang = "ar";
    vi.stubGlobal(
      "fetch",
      vi.fn(() =>
        Promise.resolve(
          Response.json({ channels: { fcm: 2 }, countable: true, users: 2 })
        )
      )
    );

    renderArabic();

    expect(
      await screen.findByText(/مستلمان مطابقان/u, undefined, { timeout: 2000 })
    ).toBeInTheDocument();
    document.documentElement.lang = "";
  });

  it("shows the Arabic zero form and the unreachable note", async () => {
    document.documentElement.lang = "ar";
    vi.stubGlobal(
      "fetch",
      vi.fn(() =>
        Promise.resolve(
          Response.json({ channels: {}, countable: true, users: 0 })
        )
      )
    );

    renderArabic();

    expect(
      await screen.findByText(/لا مستلمين مطابقين/u, undefined, {
        timeout: 2000,
      })
    ).toBeInTheDocument();
    expect(screen.getByText(/لا أحد/u)).toBeInTheDocument();
    document.documentElement.lang = "";
  });
});
