import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { XFormDatePicker } from "../components/x-form-date-picker";
import { FormDataProbe, TestForm } from "./test-harness";

/** Well ahead of UTC, where local midnight is the previous day in UTC. */
const AHEAD_OF_UTC = "Asia/Kolkata";

/** The ISO calendar date for a day in the month the calendar opens on. */
function isoForDay(day: number): string {
  const today = new Date();
  const month = String(today.getMonth() + 1).padStart(2, "0");

  return `${today.getFullYear()}-${month}-${String(day).padStart(2, "0")}`;
}

/**
 * Each day cell carries its own local ISO date, so a test can click a known day
 * and compare against that same string rather than a rendered label.
 */
async function clickDay(iso: string): Promise<void> {
  const cell = document.querySelector<HTMLButtonElement>(
    `td[data-day="${iso}"] button`
  );

  if (!cell) {
    throw new Error(`No calendar cell for ${iso}`);
  }

  await userEvent.click(cell);
}

function submittedValue(name: string): unknown {
  return JSON.parse(screen.getByTestId("form-data").textContent ?? "{}")[name];
}

describe("XFormDatePicker", () => {
  beforeEach(() => {
    vi.stubEnv("TZ", AHEAD_OF_UTC);
  });

  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it("submits the calendar date the user clicked, not an instant", async () => {
    render(
      <TestForm initialData={{ available_on: null }}>
        <XFormDatePicker label="Available on" name="available_on" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/available on/iu));
    const target = isoForDay(15);
    await clickDay(target);

    // A Date here would serialise through toISOString() and store the 14th.
    expect(submittedValue("available_on")).toBe(target);
  });

  it("keeps a stored calendar date on its own day", () => {
    render(
      <TestForm initialData={{ available_on: "2026-09-07" }}>
        <XFormDatePicker label="Available on" name="available_on" />
        <FormDataProbe />
      </TestForm>
    );

    // Read with new Date() this parses as UTC midnight and shows the 6th.
    expect(screen.getByLabelText(/available on/iu)).toHaveTextContent("7");
  });

  it("submits a range as calendar dates too", async () => {
    render(
      <TestForm initialData={{ window: null }}>
        <XFormDatePicker label="Window" mode="range" name="window" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/window/iu));
    const from = isoForDay(10);
    await clickDay(from);

    // Both ends are calendar-date strings. A `{ from: Date }` would serialise
    // to an instant and shift the day exactly as a single date did.
    expect(submittedValue("window")).toEqual({ from, to: from });
  });

  it("reads a stored string range back onto the calendar", () => {
    render(
      <TestForm
        initialData={{ window: { from: "2026-09-07", to: "2026-09-09" } }}
      >
        <XFormDatePicker label="Window" mode="range" name="window" />
        <FormDataProbe />
      </TestForm>
    );

    expect(screen.getByLabelText(/window/iu)).toHaveTextContent("7");
    expect(screen.getByLabelText(/window/iu)).toHaveTextContent("9");
  });

  it("clears to null rather than an invalid date", async () => {
    const selected = isoForDay(12);

    render(
      <TestForm initialData={{ available_on: selected }}>
        <XFormDatePicker label="Available on" name="available_on" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/available on/iu));
    // Clicking the selected day again deselects it.
    await clickDay(selected);

    expect(submittedValue("available_on")).toBeNull();
  });
});

describe("XDatePicker presets and caption", () => {
  beforeEach(() => {
    vi.stubEnv("TZ", AHEAD_OF_UTC);
  });

  afterEach(() => {
    vi.unstubAllEnvs();
  });

  it("hides the past presets on a future-only field", async () => {
    render(
      <TestForm initialData={{ expires_on: null }}>
        <XFormDatePicker futureOnly label="Expires on" name="expires_on" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/expires on/iu));

    expect(screen.queryByText("Yesterday")).toBeNull();
    expect(screen.getByText("Tomorrow")).toBeInTheDocument();
    expect(screen.getByText("In a week")).toBeInTheDocument();
  });

  it("keeps the past presets by default", async () => {
    render(
      <TestForm initialData={{ seen_on: null }}>
        <XFormDatePicker label="Seen on" name="seen_on" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/seen on/iu));

    expect(screen.getByText("Yesterday")).toBeInTheDocument();
  });

  it("picks the year from the caption dropdown, not month arrows", async () => {
    render(
      <TestForm initialData={{ available_on: null }}>
        <XFormDatePicker label="Available on" name="available_on" />
        <FormDataProbe />
      </TestForm>
    );

    await userEvent.click(screen.getByLabelText(/available on/iu));

    const yearSelect = document.querySelector<HTMLSelectElement>(
      "select[aria-label*='year' i], select[name='year']"
    );

    expect(yearSelect).not.toBeNull();
    const years = Array.from(yearSelect?.options ?? []).map(
      (option) => option.value
    );

    const thisYear = new Date().getFullYear();
    expect(years).toContain(String(thisYear - 100));
    expect(years).toContain(String(thisYear + 25));
    expect(years).not.toContain(String(thisYear - 101));
  });
});
