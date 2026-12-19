import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";

vi.mock("@inertiajs/react", () => ({
  Link: ({
    children,
    href,
    ...rest
  }: {
    children?: React.ReactNode;
    href: string;
  }) => (
    <a href={href} {...rest}>
      {children}
    </a>
  ),
}));

const { NameLink } = await import("../name-link");

describe("NameLink", () => {
  it("is a plain link with the native title when there is no card", () => {
    render(
      <NameLink href="/people/1" title="Ada Lovelace">
        Ada Lovelace
      </NameLink>
    );

    const link = screen.getByRole("link", { name: "Ada Lovelace" });
    expect(link).toHaveAttribute("href", "/people/1");
    expect(link).toHaveAttribute("title", "Ada Lovelace");
  });

  it("keeps the link and mounts the card only once it opens", async () => {
    render(
      <NameLink hoverCard={<p>Key facts</p>} href="/people/1">
        Ada Lovelace
      </NameLink>
    );

    expect(screen.queryByText("Key facts")).not.toBeInTheDocument();

    const link = screen.getByRole("link", { name: "Ada Lovelace" });
    expect(link).toHaveAttribute("href", "/people/1");

    await userEvent.hover(link);

    expect(await screen.findByText("Key facts")).toBeInTheDocument();
  });
});
