---
paths:
  - "resources/js/components/x/form/**"
  - "resources/js/components/x/components/**"
---

# Form

## Pick the container: sheet, page or dialog

| Form | Container |
| --- | --- |
| Few fields, one group, no uploads or rich text | `XFormSheet` |
| Sections, uploads, an editor, a repeater, a matrix, or work that takes minutes | Page (`add.tsx` / `edit.tsx`) + `XForm` |
| "Delete this?", "Discard changes?", important notices | `AlertDialog` / `Dialog` |

Small forms use `XFormSheet`, not a modal dialog. A page form's actions portal into the `XPage` header (`inPageHeader`).

## XForm and XFormSheet share one core; keep method/url reactive

Both forms build on `useXFormCore` (use-x-form-core.ts), not on `useForm` directly. Add shared behaviour there, not in one of the two shells. ⌘/Ctrl+S (`useSubmitShortcut`), the history blocker and the navigation guard live in `useXFormCore` and the shared hooks (`useNavigationGuard`, `useHistoryBlocker`), never in one shell.

`useNavigationGuard` guards unsaved changes. It prompts through the app's own dialog and never uses `window.confirm`.

Inertia captures the method/url callbacks once on mount, so the core passes stable getters that read through refs. That is what makes one mounted `XFormSheet` serve both create and edit — do not reintroduce a `key={uuid}` remount hack at the call site.

`transform` is registered once on mount, not per submit, so Precognition validates the same payload shape the submit sends.

`XFormSheet` calls `setDefaults` (not just `setData`) on open, so Reset returns to the opened row rather than the empty first-mount state, and clears errors from the previous open.

Field wrappers bind via `useXField`, which supports dot/array paths (`bottles.0.name`) and exposes the full Precognition surface (validate/touch/valid/invalid/clearError). Prefer `setValueAndValidate` over `setValue` + `validate`.

## One field surface — every control applies `fieldSurface` explicitly, none inherit it

`x-field.tsx` exports the canonical surface shared by every control — see its
docblock for the current value, which this file does not restate because it
goes stale.

    fieldSurface        // see the docblock in x-field.tsx
    fieldSurfaceRings   // focus-within ring, matched to Input/Button
    fieldSurfaceInvalid // invalid border + ring, matched to Input

Every control applies `fieldSurface` itself — including the ones built on
`InputGroup` (`XInputBox`, `XTextArea`, `XMoney`, `XPassword`, `XPhone`) — none
of them may rely on inheriting it from a registry file. The surface lives in
the `x` layer, not in `components/shadcn/ui/**`, because that folder is
overwritten wholesale by `pnpm dlx shadcn add --overwrite` (`.ai/rules/shadcn.md`)
and cannot hold a project contract: a resync is free to change `Input`'s
radius, border and light-mode background all at once, and any control that
merely inherited the old values would silently go out of sync with the ones
that apply `fieldSurface` explicitly. Applying it is what lets `cn`
(tailwind-merge) resolve the conflict in the project's favour regardless of
what a future resync ships — see the docblock for why that requires spelling
out every token, not just the ones that currently differ from the registry
default.

The **`Button`-based popover triggers** (`XDropdown`, `XDatePicker`,
`XTimePicker`) need it for a second reason beyond the registry-sync risk:
`Button`'s `outline` variant uses `border-border`, a different colour token
from `border-input` even before any resync.

Do not hand-write focus or invalid rings. `Button` and `Input` (`components/shadcn/ui/`) already ship the focus and invalid rings; setting `aria-invalid` is enough. A hand-rolled `error && "border-destructive"` gives you the border without the ring, which is how `XDropdown` drifted.

## Async option loaders: stabilise with refs, never with memo deps

`XDropdown` and `XTags` both fetch options; both share `use-async-options.ts`. Add search/pagination behaviour there, not in one of the two.

Callers pass `onLoad`/`transform` inline, so their identity changes on every parent render — and inside an `XForm` that is every keystroke in any field. Depending on them in a `useMemo`/`useCallback` dep array refetches (and resets pagination to page 1) while the list is open. Hold them in refs and key the memo on `[isAsync, url]` only.

The hook guards ordering twice on purpose: an `AbortSignal` per request (passed to the loader, so a custom `onLoad` can cancel too) plus a sequence number checked after the `await`. The signal alone is not enough — a loader that ignores it still resolves and would write a stale result over a newer one.
## Every control needs htmlFor on XField, and an entry in field-contract.test.tsx

`XField` derives the error and description node ids from its `htmlFor`. A control that sets `aria-describedby={fieldDescribedBy({ id })}` but omits `htmlFor` points at an id that is never rendered, so the error shows on screen and is never announced.

This is easy to miss on group controls (radio, checkbox group, toggle group, rating) because they pass `label` to `XField` but have no single labelable element. Pass `htmlFor={controlId}` anyway.

`field-contract.test.tsx` is what catches it. Add every new control to its case list; a control missing from it can carry this bug unnoticed.

Adding a field means three things: the standalone control in `x/components/`, the wrapper in `x/form/components/`, and a contract-test entry.

## useXField callbacks are stable — keep them that way, and hoist option arrays

Every field consumes one context, so a keystroke in any field re-renders all of them. That is cheap for the wrappers; what keeps it cheap for the expensive controls is `React.memo` on `XDropdown`, `XTiptapEditor` and `XFileUploader`.

That memo only works because `useXField` builds `setValue`/`validate`/`setValueAndValidate`/`touch`/`clearError` once (via a ref to the live form) instead of per render. Do not reintroduce per-render closures there — it silently un-memoises every heavy control.

A caller passing `options={[...]}` inline allocates a new array each render and defeats the memo for that field. Hoist option arrays to module constants. Do not "fix" this with a deep-compare in the memo.
