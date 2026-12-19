import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { SmsEstimate, type SmsEstimateData } from "../sms-estimate";

const mockT = vi.hoisted(
  () => (key: string, values?: Record<string, unknown>) =>
    values === undefined ? key : `${key} ${JSON.stringify(values)}`
);

vi.mock("@/lib/i18n", () => ({ t: mockT, useT: () => mockT }));

const estimate: SmsEstimateData = {
  daily_remaining: 100,
  encoding: "gsm7",
  recipients: 2,
  refusal: null,
  segments: 2,
  send_day: "2026-11-01",
  total_segments: 4,
};

describe("SmsEstimate", () => {
  it("shows recipients and segments, with no cost", () => {
    render(<SmsEstimate estimate={estimate} />);

    const text = screen.getByTestId("sms-estimate").textContent ?? "";

    expect(text).toContain("ui.campaigns.sms_estimate.recipients");
    expect(text).toContain('"count":4');
    expect(text).toContain("GSM7");
    expect(screen.queryByRole("alert")).toBeNull();
  });

  it("explains a refusal and leaves the remaining count out when the cap is off", () => {
    render(
      <SmsEstimate
        estimate={{ ...estimate, daily_remaining: null, refusal: "daily_cap" }}
      />
    );

    expect(screen.getByRole("alert").textContent).toContain(
      "ui.campaigns.sms_estimate.daily_cap"
    );
    expect(screen.getByTestId("sms-estimate").textContent).not.toContain(
      "sms_estimate.remaining"
    );
  });
});
