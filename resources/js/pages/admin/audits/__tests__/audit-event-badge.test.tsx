import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";
import {
  AuditEventBadge,
  auditEventVariant,
} from "../_components/audit-event-badge";

describe("auditEventVariant", () => {
  it.each([
    ["roles.granted", "destructive"],
    ["roles.revoked", "destructive"],
    ["permissions.granted", "destructive"],
    ["permissions.revoked", "destructive"],
    ["impersonation.started", "destructive"],
    ["auth.failed", "destructive"],
    ["auth.lockout", "destructive"],
    ["auth.login", "outline"],
    ["auth.logout", "outline"],
    ["created", "secondary"],
    ["updated", "secondary"],
    ["deleted", "secondary"],
    ["privacy.erased", "secondary"],
  ] as const)("maps %s to %s", (event, variant) => {
    expect(auditEventVariant(event)).toBe(variant);
  });
});

describe("AuditEventBadge", () => {
  it("renders the event name with its mapped variant", () => {
    render(<AuditEventBadge event="roles.granted" />);

    expect(screen.getByText("roles.granted")).toHaveAttribute(
      "data-variant",
      "destructive"
    );
  });
});
