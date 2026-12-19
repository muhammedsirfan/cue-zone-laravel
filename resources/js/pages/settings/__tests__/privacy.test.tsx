import { render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", () => ({ Head: () => null }));

const { default: Privacy } = await import("../privacy");

const notice = {
  contact: {
    address: null,
    designation: "Privacy contact",
    email: "privacy@example.com",
    name: null,
    phone: null,
  },
  extra_rights: [] as [string, string][],
  grievance_days: 30,
  organisation: "Acme",
  regulator: null as string | null,
  url: null,
};

describe("Privacy", () => {
  it("names no country, regulator or officer by default", () => {
    const { container } = render(<Privacy notice={notice} />);

    expect(screen.getByText("Privacy contact")).toBeTruthy();
    expect(container.textContent).not.toMatch(
      /India|Grievance Officer|Nomination|Data Protection Board/u
    );
    expect(screen.queryByText(/you can complain to/u)).toBeNull();
  });

  it("points to the configured regulator", () => {
    render(
      <Privacy
        notice={{ ...notice, regulator: "the national data protection board" }}
      />
    );

    expect(
      screen.getByText(/complain to the national data protection board/u)
    ).toBeTruthy();
  });

  it("lists the rights a project adds", () => {
    render(
      <Privacy
        notice={{
          ...notice,
          extra_rights: [["Nomination", "someone to act for you."]],
        }}
      />
    );

    expect(screen.getByText("Nomination")).toBeTruthy();
  });

  it("falls back to a neutral title when none is configured", () => {
    render(
      <Privacy
        notice={{
          ...notice,
          contact: { ...notice.contact, designation: null },
        }}
      />
    );

    expect(screen.getByText("Privacy contact")).toBeTruthy();
  });
});
