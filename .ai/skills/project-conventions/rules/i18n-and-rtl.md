# RTL and UI translations

How the foundation renders right to left and translates the shell. Copy the closest sibling when adding a new translatable surface.

## Locale and direction

- A signed-in user's language is `users.locale`, when `config('app.locales')` (`APP_LOCALES`, default `en,ar`) lists it; otherwise, and for every guest, the locale is `APP_LOCALE`. There is no session switcher, no `Accept-Language` guess and no browser auto-detect on the web side — a per-person guess would change a staff UI per viewer.
- `SetWebLocale` applies it. It must stay in the web group directly before `HandleInertiaRequests`, which computes `direction` and the `translations.{locale}` once prop from the locale in force. It restores the previous `app.locale` on terminate, because `setLocale()` overwrites that config key and a long-lived worker would leak it into the next request. It is also first in the middleware priority list ahead of throttling and route binding, so their 404 and 429 pages follow the language. `DocumentLocale` (mounted in `app.tsx`) keeps `<html dir lang>` in step with the page props on every Inertia visit.
- Users pick the language on the profile page (`LanguageField`, hidden when one locale is listed); `ProfileUpdateRequest` validates it with `Rule::in(config('app.locales'))`. `User::preferredLocale()` makes mail and notifications follow it, falling back to `app.default_locale` (APP_LOCALE, which `setLocale()` never overwrites) rather than the active request's language. The select's "Default" entry posts an empty value, which clears the choice; list `APP_LOCALE` in `APP_LOCALES`. The column is exported by `UserDataExporter` and cleared by `UserEraser`.
- `App\Support\Direction::of($locale)` returns `ltr` or `rtl` from the base language subtag (RTL set: ar, arc, ckb, dv, fa, he, ps, sd, ug, ur, yi).
- `HandleInertiaRequests` shares `direction` per request and `translations` as a once prop keyed `translations.{locale}` (the `ui` group, English filling missing keys). The root view reads `dir` from the page props, so HTML and React agree.
- The app is wrapped in Base UI's `DirectionProvider` via `withApp`; components read the direction with `useDirection()` from `@/components/shadcn/ui/direction`.

## Translations

- One English source: `lang/en/ui.php`. Arabic lives in `lang/ar/ui.php`. Both must carry the same keys and placeholders (`tests/Feature/Foundation/TranslationParityTest.php` enforces parity).
- Read strings with `useT()` from `@/lib/i18n`: `const t = useT(); t("ui.group.key", { name })`. Interpolation uses `:name` placeholders; `:names` is filled before `:name` (longest first). A missing key returns the key itself, so a forgotten string surfaces as its key instead of blank space.
- `t()` output is plain text — never pass it to `dangerouslySetInnerHTML`.
- The `translations` prop is a once prop keyed by locale, so a client that changes language does not replay the old catalogue; English fills any key the active locale lacks.

## Adding a key

1. Add the key to `lang/en/ui.php` (nested under a group, e.g. `ui.users.create`).
2. Add the same key to `lang/ar/ui.php` with the Arabic value.
3. Keep placeholders identical in both files.
4. Use `t("ui.group.key", { name })` at the call site.

## Vitest mocks

The frontend suite has no PHP, so tests put the strings they need into their `usePage` mock. Shared strings live in `resources/js/test/translations.ts` — add an entry there when a component under test reads a new key, and mirror it in the mock.

## Forms

- Forward `dir` and `lang` to the control in `XFormInput`, `XFormTextArea` and `XFormEditor` for content fields, so the typed value and its direction follow the field's content.
- What stays LTR inside an RTL page: OTP digits, phone numbers, and numeric, `email`, `url` and `tel` inputs, which default to `dir="ltr"`.

## Sheets and sidebar

- Sheet side and sidebar side follow the direction: sheets open from the inline end, and the sidebar docks to the inline end in RTL. Do not hardcode `side="right"` for chrome that should follow direction.

## Mobile API

- Mobile API locales default to `en,ar` (`MOBILE_LOCALES`). A client sending `Accept-Language: ar` gets Arabic messages; anything else falls back to `app.locale`. Set `MOBILE_LOCALES` in `.env` to change the supported set.

## Browser sweep

`tests/Browser/RtlTest.php` (group `browser`) sweeps the dashboard in Arabic at eight viewports: `<html dir="rtl" lang="ar">`, no overflow, no JS errors, axe, no raw `ui.` keys, sidebar docked right, sheet opening from the left with Close in its left half.

## Classes

- Use logical classes only (`ms`/`me`, `ps`/`pe`, `start`/`end`, `text-start`/`text-end`, `border-s`/`border-e`, `rounded-s`/`rounded-e`). See `.ai/rules/js.md` → "Direction and UI strings".
- Never add `rtl:space-x-reverse`; Tailwind v4 `space-x` is already logical — prefer `gap`.