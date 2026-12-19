---
paths:
  - "resources/js/**"
---

# Js

## Component files are kebab-case; their exports stay PascalCase

Every file under resources/js is kebab-case, including the first-party `components/x/**` library. The exported identifier keeps PascalCase: `x-data-table.tsx` exports `XDataTable`, `x-form-sheet.tsx` exports `XFormSheet`.

This is enforced by Biome's `useFilenamingConvention` (error). The `components/x/**` tree was originally PascalCase and was renamed to satisfy it — do not reintroduce `XFoo.tsx`, and do not add a per-directory override to allow it.

## Client gating: fail closed, and never match permissions by suffix

`useAbility()` returns false for every `can*` when given no entity, so a forgotten `entity` prop hides actions instead of offering them to everyone. Always pass `entity` to `<XDataTable>` — it gates create/edit/delete/bulk/export/reorder and, through `CellEntityContext`, the inline editable cells.

Nav gating lives in `useNavItems()` (used by both `AppSidebar` and the ⌘K palette, so they cannot disagree). It matches `{action}.{entity}` exactly, where `action` defaults to `read`. Never match on the entity suffix: `"impersonate.users".endsWith(".users")` is true, which used to reveal the Users management item to any sub-role holding the delegatable `impersonate.users`.

It also fails closed: an item declaring no `permission` is shown to nobody. See `.ai/rules/config.md` before adding a nav entry — the `action` default is wrong for entities that declare no read action.

Client gating is convenience only — the server must enforce the same thing.

## Regenerate Wayfinder with Vite, not a bare `artisan wayfinder:generate`

The custom output path (`path: "resources/js/generated"`) is set on the **Vite plugin** in vite.config.ts, not in package config. A bare `php artisan wayfinder:generate` does not see it and writes to its defaults, `resources/js/actions/` and `resources/js/routes/`. Nothing imports those, so `generated/` silently goes stale while the run looks like it succeeded.

Regenerate with `pnpm run build` or the dev server, which is the normal path. If you must use the CLI, always pass the path so it writes where the imports point:

```bash
php artisan wayfinder:generate --path="resources/js/generated" --with-form
```

(`--with-form` matches the plugin's `formVariants: true`.) `resources/js/{actions,routes,wayfinder}/` are all gitignored, so a stray run leaves orphan files rather than a bad commit — `rm -rf` them and regenerate.

## Dates

- Format every date through `@/lib/datetime` (`formatDate`, `formatDateTime`, `formatTime`, `toDateString`). Never call `toLocaleString` or a bare `Intl.DateTimeFormat`.
- The output is fixed for every viewer: `07 Sep 2026` and `07 Sep 2026 05:30 PM IST`.
- A zone-less `yyyy-MM-dd HH:mm:ss` is read as UTC. A bare `yyyy-MM-dd` is a calendar date and is never shifted.

## Responsive layouts — breakpoint convention

Responsive classes target `md` for phone vs. tablet and `lg` for the docked sidebar; layout switches use `md` and `lg` only (`sm` is for small tweaks such as a header label collapsing, never a layout switch).

## Direction and UI strings

Classes must be logical — use `ms`/`me`, `ps`/`pe`, `start`/`end`, `text-start`/`text-end`, `border-s`/`border-e`, `rounded-s`/`rounded-e`. `tests/Arch/LogicalClassesTest.php` enforces this, exempting `rtl:`/`ltr:` variants and `data-[side=…]` placement scopes. Never add `rtl:space-x-reverse` — Tailwind v4 `space-x` is already logical; prefer `gap`. Read the direction with `useDirection` from `@/components/shadcn/ui/direction`.

UI strings go through `useT()` from `@/lib/i18n`, with keys in `lang/en/ui.php` and `lang/ar/ui.php` (both, same keys and placeholders — `tests/Feature/Foundation/TranslationParityTest.php` enforces it). Vitest mocks provide strings via `resources/js/test/translations.ts`.
