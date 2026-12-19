---
name: ultracite
description: Ultracite/Biome code standards for TypeScript, React and JSX. Use when writing, reviewing or fixing lint issues in resources/js.
---

# Ultracite Code Standards

This project uses **Ultracite**, a zero-config preset that enforces strict code quality standards through automated formatting and linting.

## Quick Reference

- **Format code**: `pnpm dlx ultracite fix`
- **Check for issues**: `pnpm dlx ultracite check`
- **Diagnose setup**: `pnpm dlx ultracite doctor`

Biome (the underlying engine) provides robust linting and formatting. Most issues are automatically fixable.

---

## What the configs own

Style, correctness, a11y, React and test-hygiene rules live in `biome.jsonc` (Ultracite preset plus project overrides) and run on every edit through the `PostToolUse` hook (`pnpm run fix`). Judge style by that config, not by prose here. Project-specific overrides worth knowing before you fight a diagnostic:

- `components/shadcn/**` and `components/vendor/**` are linted for correctness only — see `.ai/rules/shadcn.md`.
- File names under `resources/js` are kebab-case (`useFilenamingConvention`) — see `.ai/rules/js.md`.

---

## When Biome Can't Help

Biome's linter will catch most issues automatically. Focus your attention on:

1. **Business logic correctness** - Biome can't validate your algorithms
2. **Meaningful naming** - Use descriptive names for functions, variables, and types
3. **Architecture decisions** - Component structure, data flow, and API design
4. **Edge cases** - Handle boundary conditions and error states
5. **User experience** - Accessibility, performance, and usability considerations
6. **Documentation** - Add comments for complex logic, but prefer self-documenting code

---

Most formatting and common issues are automatically fixed by Biome. Run `pnpm dlx ultracite fix` before committing to ensure compliance.
