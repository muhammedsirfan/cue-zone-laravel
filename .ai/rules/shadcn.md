---
paths:
  - "resources/js/components/shadcn/**"
  - "resources/js/components/vendor/**"
  - "resources/js/components/ui/**"
---

# Shadcn

## components/shadcn/ui holds ONLY official shadcn registry components

Every file there maps 1:1 to `https://ui.shadcn.com/r/styles/base-mira/<name>.json`. Nothing else goes in that folder — it must stay safe to re-run `pnpm dlx shadcn add <name> --overwrite` against.

Everything else has its own home:

- `components/vendor/data-table/**` — diceui registry table primitives
- `components/vendor/editor/**` — shadcn-io minimal-tiptap
- `components/vendor/color-picker.tsx` — shadcn-io color picker
- `components/ui/**` — our own shadcn-style primitives that no registry ships (`otp-field.tsx`)
- `components/x/**` — the first-party library
- `components/shell/**` — application chrome (sidebar, nav, header, logo, headings). It renders on every page; dashboard widgets live separately in `components/x/dashboard/`.

## Registry code is linted for correctness only

biome.jsonc has an override for `components/shadcn/**` and `components/vendor/**` switching off the style/a11y rules (noArrayIndexKey, noShadow, useDestructuring, noNestedTernary, useKeyWithClickEvents, ...). Correctness rules stay on. Fix genuine bugs and report upstream rather than suppressing inline — `biome-ignore` comments for the disabled rules get flagged as unused suppressions.

## The raw registry JSON is pre-transform — never diff against it directly

Fetching `https://ui.shadcn.com/r/styles/base-mira/<name>.json` gives you _source_, not what lands on disk. The CLI rewrites three things at `add` time:

1. `<IconPlaceholder lucide="XIcon" hugeicons="..." ... />` → `<XIcon />` + a `lucide-react` import, per `iconLibrary`.
2. `"use client"` → stripped, because `rsc: false`.
3. `cn-*` prefixed classes → resolved against `components.json`. Verified by running the CLI: `cn-font-heading` is emitted as **`font-heading`**, and `cn-menu-target` / `cn-menu-translucent` are **dropped entirely** (they are gated on `menuColor` and `menuAccent`). `components.json` has `rtl: true`, so `cn-rtl-flip` is emitted as `rtl:rotate-180` and physical classes arrive already logical (`ms-*`, `start-*`, `text-start`).

So `cn-*` is an internal registry convention, not something this project is missing. Nothing defines those classes — not `shadcn/tailwind.css` (4.20.1 or 4.21.0; it only ships `no-scrollbar`, `scroll-fade-*`, `shimmer-*`), not the `cn` npm package (which ships zero CSS — it is only a clsx + tailwind-merge replacement), and not `app.css`. Adopting them verbatim would just add dead classes.

Also format both sides with this project's own Biome config before diffing, or JSX prop order and Tailwind class order swamp the real changes.

## `cn` comes from the `cn` package, not `@/lib/utils`

This project uses the [`cn`](https://github.com/shadcn-ui/cn) package, so `import { cn } from "cn"` is the one correct spelling — the same thing `shadcn add` writes, which means synced components need no import rewriting. `clsx` and `tailwind-merge` are gone as direct dependencies, and `resources/js/lib/utils.ts` was deleted. `cn` also re-exports `clsx`, `twMerge` and `twJoin` if you need them.

`components.json` still declares `"utils": "@/lib/utils"`, pointing at a file that no longer exists. That is only a hint for the CLI; if a registry item ever makes it recreate that file, it will scaffold the old `clsx` + `tailwind-merge` wrapper — delete it and keep importing from `"cn"`.

Do not add `cn build`. It compiles a project-specific table subset, but the weight is in the engine, not the tables: measured on this repo it saves 1.4 KB gzipped while adding a build step and a `--safelist` to maintain for dynamically constructed class names.

## Deliberate divergences from upstream — do not "fix" these

- `toast.tsx` — **stock, keep it that way.** Toasts moved off `sonner` onto the Base UI `toast` registry component. The app-level listeners (`useFlashToast`, `useTransportToast`) deliberately live in `components/x/toast-bridge.tsx`, mounted next to `<Toaster />` in `app.tsx`, so the registry file stays syncable. Do not move them back inside `Toaster` — that fork is what made the old `sonner.tsx` the worst-diverged file in the tree.
- `command.tsx` — keeps `<DialogHeader>` **inside** `<DialogContent>` and keeps the `<Command>` root inside `CommandDialog`. Upstream moved the header out and dropped the root; both break this app's command palette.
- `sidebar.tsx` — keeps `group-data-[collapsible=icon]:pointer-events-none` on the group label so the collapsed, invisible label cannot capture clicks. Upstream removed it.
- `sidebar.tsx` — **hand-ported for RTL**: `shadcn migrate rtl` was not run over it, so the logical classes (`ms-*`, `end-*`, `text-start`, `pe-*`, `border-s`, `after:start-full`) and `rtl:rotate-180` on the trigger icon were applied by hand against the upstream output. The `side` prop stays physical (`left | right`) and its side-scoped classes stay; `AppSidebar` picks the side from `useDirection()`. Re-port these after an `add sidebar --overwrite`.
- `sheet.tsx` — keeps its side-scoped translates and borders physical (`data-[side=left]:...`), unlike the migrate output, because `side` is a physical prop here. The arch test exempts `side=` scopes.
- `vendor/color-picker.tsx` — the hue and alpha gradients carry an `rtl:` twin, because the Base UI slider follows `DirectionProvider` and runs right to left. The 2D colour area stays physical: its thumb is placed by a `left:` percentage.
- `data-table/data-table.tsx` — two additions, both needed after a sync:
  - `getRowProps?: (row) => React.ComponentProps<"tr">`, spread onto every body row (including `DraggableRow`, which merges it with the drag transform and `isDragging` class). It is what makes `XDataTable` rows clickable; the prop is deliberately generic so no app logic lives in the registry file — the href resolution and the click guard are in `components/x/table/row-click.ts`. Drop it and rows silently stop navigating.
  - `ROW_STATE_STYLES` on every body row. **Row backgrounds do not work in these tables**: `getCommonPinningStyles` gives every cell an opaque `background` as an inline style, a `<td>` paints above its `<tr>`, and an inline style beats any class — so `hover:bg-muted/50` and `data-[state=selected]:bg-muted` on the row are painted over and invisible. Row state travels down as `--row-bg` instead, which the cells read via `background: var(--row-bg, var(--background))` in `lib/data-table.ts`. The two halves only work together: change one and the hover/selected/dragging tints vanish with no error. `tests/Browser/DataTableRowClickTest.php` guards it.

## Raising a toast

Import from `@/lib/toast`, never from `ui/toast.tsx` directly:

    import { toast } from "@/lib/toast";
    toast.error("Failed to save");
    toast.error("Connection lost.", { id: "network" });   // repeats collapse into one

That wrapper maps the app's `toast.error(msg, opts)` shape onto Base UI's single `manager.add({ type, title })`. The types it accepts (`success | info | warning | error | loading`) line up with `FlashToast` in `types/ui.ts` and with `App\Helpers\Toast`, so a backend flash needs no translation.

An `action` renders the `ToastAction` button the registry `ToastList` already mounts (Base UI renders nothing there without `actionProps`, so untouched calls are unaffected). Clicking it dismisses the toast unless `keepOpen` says otherwise:

    toast.success("Product deleted.", {
      action: { label: "Undo", onClick: () => restore(product) },
    });
    toast.error("Upload failed", {
      action: { keepOpen: true, label: "Retry", onClick: retry },
    });

A toast carrying an action auto-dismisses after 10s rather than the provider's 5s default, so there is time to read it and click; pass `timeout` to override.

`toast.update(id, {...})` takes the same `action` shape, and **replaces** rather than merges — an update that omits `action` clears the one already there.

Promise stages take an action too. Each stage accepts a bare string or a full `{ title, description?, action?, timeout? }`, which is how a failed job offers a retry:

    toast.promise(upload(file), {
      error: (reason) => ({
        action: { label: "Retry", onClick: () => upload(file) },
        title: reason instanceof Error ? reason.message : "Upload failed",
      }),
      loading: "Uploading…",
      success: "Uploaded",
    });

This is why `toast.promise` is built on `add` + `update` here instead of the manager's own `promise()`: that one keeps the toast id private, and a stage action needs the id to dismiss the toast it belongs to. Loading toasts never get a dismiss timer (the store skips it for `type: "loading"`), whatever `timeout` a stage passes.

Server-flashed toasts get a **URL** action, not a callback: `Toast::success('Product deleted.', ['label' => 'View products', 'url' => ...])` flashes it, `use-flash-toast` turns it into `router.visit(url)`. Broadcast notifications use the same `{label, url}` shape (see `BackupCompleted`). A flashed action may add `method` (`patch`/`post`) and `data`, which `use-flash-toast` visits with `preserveScroll`: that is how a soft delete offers Undo from the server flash, so the client raises no second toast.

Base UI hides the **close** button from the accessibility tree until the toast is expanded or focused, but never the **action** button — so `getAllByRole("button")` inside a toast returns the actions only, and action labels are announced with the toast. Query the close button by its `Close toast` label instead.

For work that has **no other progress affordance**, use `toast.promise` so one toast walks `loading → success | error` (the manager sets the type, so the icon follows, and it re-throws on rejection):

    const { url } = await toast.promise(uploadTemporaryFile(file, "editor"), {
      error: (reason) => (reason instanceof Error ? reason.message : "Upload failed"),
      loading: "Uploading image…",
      success: "Image uploaded",
    });

Do **not** reach for it when something else already reports the outcome — that is duplicate noise. Evaluated and deliberately left alone: the file uploader (inline per-file card, and its uploads are cancellable, so an abort would flash a false "failed"), inline cell edits (inline spinner, and a table edit spree would spam), drag reorder (optimistic move is self-evident), and every CRUD write (the controller already flashes via `App\Helpers\Toast`). Export is a native navigation, not a promise.

The manager is module scope, so it survives React unmounts. In tests, `cleanup()` does not clear queued toasts — call `toast.dismiss()` in an `afterEach` or they leak into the next test in the file.

## Use `Spinner` and `Kbd`, don't hand-roll them

Loading indicators go through `<Spinner />` (`ui/spinner.tsx`), never a bare `<Loader2 className="animate-spin" />`. It defaults to `size-4`; pass `className` to resize or recolour.

Keyboard hints go through `<Kbd>` / `<KbdGroup>` (`ui/kbd.tsx`). `input-group.tsx` and `tooltip.tsx` already style `**:data-[slot=kbd]:*`, so a hand-rolled `<kbd>` silently misses that styling, and hard-coded colours ignore the theme tokens.
