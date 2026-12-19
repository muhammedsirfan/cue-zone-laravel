# Frontend List Pages — `XPage`, `XDataTable`, editable cells

Contents: `XDataTable` essentials; Editable cells — `resources/js/components/x/table/cells/`; Detail / show page; Permissions on the frontend; Other hooks (`resources/js/hooks/`).

`Example` / `examples` below is a placeholder — substitute your resource name. The **Users** index page is a real example (sheet-based CRUD (`XFormSheet`)).

A list page is: `XPage` (shell + breadcrumbs) wrapping an `XDataTable` (server-driven table). The table reads its data from a **deferred Inertia prop** identified by `propKey`, and drives all filter/sort/paginate state through URL query params (Spatie query-builder convention) that the backend `DataTable` layer understands. You define **columns** (with `cell` renderers), **actions**, and optional **inline-edit cells**, **drag reorder**, **bulk delete**, and **export**.

```tsx
import { XPage } from "@/components/x/page/x-page";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { EditableTextCell } from "@/components/x/table/cells/editable-text-cell";
import { SwitchCell } from "@/components/x/table/cells/switch-cell";
import {
  bulkDestroy as examplesBulkDestroy,
  cell as examplesCell,
  destroy as examplesDestroy,
  edit as examplesEdit,
  exportMethod as examplesExport,
  index as examplesIndex,
  reorder as examplesReorder,
  show as examplesShow,
} from "@/generated/routes/examples";
import { Entity } from "@/lib/permissions";

const columns: XDataTableColumn<Example>[] = [
  {
    id: "title",
    header: "Title",
    enableSorting: true,
    enableColumnFilter: true,
    cell: ({ row }) => (
      <EditableTextCell
        field="title"
        url={examplesCell(row.original.uuid).url}
        value={row.original.title}
      />
    ),
  },
  {
    id: "status",
    header: "Status",
    enableColumnFilter: true,
    meta: {
      label: "Status",
      variant: "multiSelect",
      options: [
        { label: "Active", value: "1" },
        { label: "Inactive", value: "0" },
      ],
    },
    cell: ({ row }) => (
      <SwitchCell
        field="status"
        url={examplesCell(row.original.uuid).url}
        value={row.original.status === 1}
      />
    ),
  },
];

const breadcrumbs: XBreadcrumbItem[] = [{ label: "Examples" }];

export default function Examples() {
  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XDataTable<Example>
        columns={columns}
        propKey="examples" // deferred Inertia prop name from the controller
        routeUrl={examplesIndex.url()} // where server visits go
        title="Examples"
        entity={Entity.Examples} // gates create/edit/delete/bulk actions
        titleButtons={[{ type: "create" }]} // "New" button → resource create route
        actions={[{ action: "view" }, { action: "edit" }, { action: "delete" }]}
        actionRoutes={{
          view: (row) => examplesShow(row.uuid).url,
          edit: (row) => examplesEdit(row.uuid).url,
          destroy: (row) => examplesDestroy(row.uuid).url,
        }}
        enableReorder
        reorderUrl={examplesReorder.url()}
        bulkDestroyUrl={examplesBulkDestroy.url()} // confirmed bulk-delete action bar
        exportUrl={examplesExport.url()} // CSV / Excel dropdown
      />
    </XPage>
  );
}
```

## `XDataTable` essentials

- Generic over the row type; rows need a stable `id`/`uuid`. Wire `propKey` to the controller's `Inertia::defer` key and `routeUrl` to the index route — the table handles skeleton, pagination, sorting, filtering, per-page, and row selection for you. For a deferred table pass **only `propKey`** (the table reads the resolved prop itself); don't also thread the prop in as `data` — `data` is for the non-deferred case, and mixing both is redundant.
- **Columns** (`XDataTableColumn<T>` = TanStack `ColumnDef` + extras):
  - `enableSorting` / `enableColumnFilter` toggle the header controls. These must line up with the backend `allowedSorts()` / `allowedFilters()` — a filterable/sortable column with no backend counterpart does nothing.
  - `meta.variant` picks the filter UI: `text | number | select | multiSelect | date | range | dateRange` (+ `options`, `range`, `unit`, `label`). Match the backend filter type (`exact`→multiSelect, `partial`→text, `rangeFilter`→range, `dateRangeFilter`→dateRange).
  - `meta.defaultHidden: true` starts the column hidden (the view menu shows it); it keeps its toolbar filter.
  - `meta.hideOnFilteredTab: true` drops the column while the active tab filters on its id (every row would repeat it). `meta.sortIds: [{ id, label }]` lets one combined column sort by several server ids: the header menu lists an asc/desc pair per entry, and each `id` must be in `allowedSorts()`.
  - `cell: ({ row }) => ...` renders the cell (often an editable cell component).
- **Summary strip** — pass `summary={<XListSummary figures={summary} />}` and `summaryProp="summary"` (a deferred prop, reloaded with the rows so the figures follow the tab, filters and search). The controller builds it with `$table->summary([ListFigure::count(...), ::oldest(...), ::sum(...), ::average(...)])`: one select over the filtered rows; a figure with no value or a zero denominator is left out. `ListFigure::sum` takes an integer minor-unit column and sends a decimal string; `ui.list_summary.money` (`:amount`) is where a project adds its currency.
- **Primary row action** — `primary: true` on an action shows the first one visible for the row as a labelled button beside the row menu.
- **Row actions** — `actions={[{ action: "view" | "edit" | "delete" | "custom" }]}` paired with `actionRoutes={{ view, edit, destroy }}` (each a `(row) => url`, built from Wayfinder with the uuid). A `custom` action takes `name`, `icon`, and `onClick(row)`. Add `show: (row) => boolean` to any action to hide it per-row from a server-computed flag (e.g. the Users table's "Login as" uses `show: (row) => row.can_impersonate` — see the impersonation section in `panels-and-roles.md`).
- **Clickable rows (automatic)** — whenever the table declares a view target, the whole row becomes a link to that record and gets `cursor-pointer`. "Declares a view target" means either `actionRoutes.view` or an `{ action: "view" }` entry in `actions`; the row resolves its href exactly the way the eye button does, so the two can never disagree. Tables with no detail page (dialog-based CRUD like Users, read-only logs like Audits/Devices) get no handler at all and are untouched. Nothing to wire — it comes from `components/x/table/row-click.ts` via the vendor `DataTable`'s `getRowProps`.
  - With no view target, a row falls back to the edit target (`actionRoutes.edit` or an `{ action: "edit" }` entry), but only for a user who can update.
  - Clicks that start inside `a, button, input, select, textarea, label, [role="checkbox"], [role="switch"], [role="menuitem"], [contenteditable="true"]` never navigate, which already covers the selection checkbox, every editable cell, the action buttons and the drag handle. Put **`data-no-row-click`** on a custom cell that needs the same exemption but isn't one of those.
  - ⌘/Ctrl-click opens the record in a new tab; a click that ends a text selection does nothing.
  - The row is deliberately **not** focusable — the "view" action button stays the keyboard/screen-reader path rather than adding a second tab stop per row.
  - A view action with its own `onClick`, or one hidden for that row by `show`, leaves the row inert: its click isn't a navigation anyone could predict.
- **Bulk actions** — `actionBarButtons` operate on selected rows; support a `dialog` confirm and a `permission: { entity, action }` gate.
- **Reorder** — `enableReorder` + `reorderUrl` (POSTs `{ ids: [...] }` to the controller `reorder`).
- **Column resizing** — `enableColumnResizing` adds a drag handle on each header's right edge (double-click to reset). Set `size` / `minSize` / `maxSize` on a column's `ColumnDef` to tune it, or `enableResizing: false` to lock one. The selection/actions columns never resize. Uses TanStack's `columnResizeMode: "onChange"` so widths track the drag live.
- **Column pinning** — `enableColumnPinning` adds Pin left / Pin right / Unpin to each header menu (sticky columns via `getCommonPinningStyles`). The selection column pins left and the actions column pins right automatically; pair with `enableColumnResizing` for a spreadsheet-style table.
- **Filter tabs** — `tabs` renders a segmented header above the toolbar for one-click preset filters. Each tab applies a filter; omit `filter` for an "All" tab that clears the selection. The active tab is derived from the live URL (survives refresh / shared links), and the bar is hidden when `tabs` is empty. Tabs use a dedicated **`tab[col]=value`** query param (not `filter[...]`), so they filter the data **without** inflating the toolbar's active-filter count or showing a filter chip. Server-side the `DataTable` builder folds `tab[col]` into the filter bag, but only for `col`s already in `allowedFilters()` (the whitelist) — so `filter.id` must match a backend `allowedFilters()` entry, and an unknown tab column is silently ignored (no 400). The filter-less "All" tab is prepended automatically — pass only the real filters. (Provide your own filter-less tab, e.g. a custom label, to opt out of the auto-prepend.)
  ```tsx
  const tabs: XDataTableTab[] = [
    { label: "Active", filter: { id: "status", value: "1" } },
    { label: "Inactive", filter: { id: "status", value: "0" } },
  ];
  // <XDataTable ... tabs={tabs} />  →  renders: All | Active | Inactive
  ```
- **Mobile layout — cards by default** — below the `md` breakpoint rows render as cards. Set `mobileLayout="scroll"` to keep the horizontal-scrolling table for dense numeric tables or wide comparisons.

  Mobile card layout uses `meta.mobile` role hints to split the visible data columns into a card's title, subtitle and fields (`resolveMobileRoles` in `components/vendor/data-table/data-table-cards.tsx`):
  - `meta.mobile: "title"` — the card heading. If no column declares `"title"`, the first column that declares **no** role at all is used instead.
  - `meta.mobile: "subtitle"` — rendered above the fields.
  - `meta.mobile: "field"` — every column marked `"field"` becomes one line of the card. Once any column declares a role this is the complete field list: nothing is picked up implicitly.
  - `meta.mobile: "hidden"` — kept off cards entirely (e.g. a wide description column).

  Declare **no** roles at all and the fallback is purely positional: the first data column becomes the title and the next three become fields.

- **Numbers — right-aligned columns** — set `meta.align: "right"` on numeric columns so they align for easy scanning (prices, counts, percentages).
- **Trash and restore** — add `restoreUrl={(row) => url}` to enable soft-delete with a Trash tab. The table adds a "Trash" tab with the `{ id: "trashed", value: "only" }` filter and swaps row actions to Restore while it is open. A table with `restoreUrl` also deletes without a confirm dialog (row and bulk): the delete is optimistic (`router.optimistic` + `withoutRow`) and the server flashes an Undo action. A table without `restoreUrl` keeps the confirm dialog, because a hard delete cannot be undone.

  **Backend:** the trashed filter is **opt-in per table, not global**. `Product::applyTableDefinition()` (`app/Models/Product.php`) takes `bool $includeTrashed = false` and appends `AllowedFilter::trashed()` only when that flag is set, so soft-deleted rows are listable *only* where a caller asks. Exactly one caller asks: `ProductController::productsTable()` (`app/Http/Controllers/Admin/ProductController.php`) passes `includeTrashed: true`, because the admin panel is the surface that can restore — which is also why the admin **export** filters identically to its list. The staff panel shares the same model definition but calls it with the default off (`app/Http/Controllers/Staff/ProductController.php`), so its list never sees trashed rows. Keep it that way in a new resource: opt in from the one controller that has the restore action, never from the shared model definition.

  Alongside it: a `restore(string $uuid)` action gated by `GateHelper::delete()` — the same authority as hard delete, not a softer one (`ProductController::restore()`, `app/Http/Controllers/Admin/ProductController.php`) — and a PATCH route registered **before** the resource route (`routes/panels/admin.php`, `Route::patch('products/{uuid}/restore', ...)`), or the resource's `{uuid}` route shadows it.

- **Panels and tabs** — `panels` adds extra tabs after the filter tabs. Each panel swaps the table for custom `content` and is tracked in `?view=`:

  ```tsx
  panels={[
    { value: "history", label: "History", content: <HistoryTimeline /> },
    { value: "related", label: "Related", content: <RelatedList /> },
  ]}
  ```

- **Row hover prefetch** — prefetch happens automatically: hovering a row triggers `router.prefetch()` after a short dwell, so the detail page starts loading before the click lands. It is desktop-only — `row-click.ts` skips coarse pointers, where a "hover" is really a tap. Requires a view target: either `actionRoutes.view` or an `{ action: "view" }` entry in `actions`.
- **Record pages — `XRecordPage`** — use `XRecordPage` when a record has multiple bodies of content (details, history, related lists). It renders a sticky header, an optional rail (moving to the right on `lg`), and tabs whose open tab lives in `?section=` and is restored on reload:

  ```tsx
  <XRecordPage
    heading="Product"
    tabs={[
      { value: "details", label: "Details", content: <Details product={product} /> },
      { value: "history", label: "History", count: audits.length, content: <HistoryTimeline audits={audits} /> },
    ]}
  />
  ```

  The tab lives in `?section=` (not `?tab=`, which a table's `tab[col]` filter tabs share a prefix with), so it survives a reload and can be linked to. `XRecordPage` reads it on mount and writes it with `router.replace` (`preserveScroll`, `preserveState`) rather than pushing — switching tabs never fills the history stack.
- **Bulk delete** — `bulkDestroyUrl` (Wayfinder `.url()` of the `{resource}.bulk-destroy` route) auto-renders a destructive "Delete" action-bar button (confirmed unless the table has Trash, see below) that sends `DELETE { ids }` (selected uuids) and reloads the deferred prop. Set `entity` so the button is permission-gated. No `onAction` wiring needed; custom bulk actions can still be added via `actionBarButtons`. Backed by `HasDataTable::deleteSelected`.
- **Export** — `exportUrl` (Wayfinder `.url()` of the `{resource}.export` route) renders an "Export" dropdown with **CSV** and **Excel** items; each downloads the **current filtered/sorted view** (it appends the live query string plus `format=csv|xlsx`). Backed by `DataTable::toCsv()` / `toXlsx()`.
- **Background export** — pass `queuedExportKey` (the `QueuedExport::key()`) next to `exportUrl` and the Export menu adds "Export CSV/Excel in background", which posts the live query string to `exports.store`; the file appears under Settings, Exports (`pages/settings/exports.tsx`). A table over the row threshold queues from the plain CSV/Excel items too.
- **Motion (built in)** — the table **crossfades** from skeleton to data when the deferred prop resolves (via `XDeferred`; skeleton fades out, table fades in — plays once, not on every filter/sort/paginate), and the **filter tabs** have a shared-element (`layoutId`) pill that slides to the active tab. Both use `motion/react` and self-disable under `prefers-reduced-motion`. Nothing to wire — it's inside `XDataTable`/`DataTableTabs`. For your own deferred sections, wrap them in `XDeferred` (same `data`/`fallback` API as Inertia's `<Deferred>`) so they get the same smooth crossfade.

### Row identity and URL state

Rows are typed `XDataTableRow` (a uuid, an id, or both). The table keys rows, selection, bulk ids and built-in action URLs by uuid first, falling back to id. Models exposed in URLs must send `uuid`.

`useServerTable` rewrites only its own keys (`page`, `perPage`, `sort`, `filter[*]`, `tab[*]`) and keeps every other query param (such as a record page's `?section=`), Reset included.

## Editable cells — `resources/js/components/x/table/cells/`

Each posts `{ field, value }` to the `url` (the `{resource}.cell` PATCH route) with optimistic update and rollback (via `useCellMutation`). Choose by type:

- `EditableTextCell` — inline text/number (enter=save, esc=cancel). `field`, `url`, `value`, `type?`.
- `SelectCell` — dropdown. `field`, `url`, `value`, `options`.
- `SwitchCell` — boolean toggle. `field`, `url`, `value` (boolean).
- `DateCell` — popover date picker. `field`, `url`, `value`, `placeholder?`.
- `ImageCell` — read-only avatar/thumbnail with title/description + preview. `src`, `title`, `description`, `alt`.

After any inline save the table reloads its rows and `summaryProp` (`CellSavedContext`), so tab counts and the summary stay true.

Read-only display cells sit beside them: `IdentityCell`, `PeopleCell` (name links open an optional `hoverCard` through `NameLink`), `StatusCell`, `MoneyCell` (`caption` takes a string or string[] joined by " · "), `ProgressCell`, `DateTimeCell` and `MetaLineCell`. They read the phone-card layout through `useIsCardCell()`.

The `url` is always built from Wayfinder: `examplesCell(row.original.uuid).url`.

## Detail / show page

The table's `view` action links to a read-only detail page (`examples/show.tsx`) — `XPage` wrapping shadcn `Card`s (no `XDataTable`/`XForm`). A common layout is a two-column grid (`lg:grid-cols-3`): record details on the left (`lg:col-span-2`) and an **audit-trail** card on the right, fed by the `audits` prop the controller returns (see `rules/backend-crud.md` → Detail page & audit trail). Render each audit as an event `Badge` + user + timestamp with the per-field `old → new` diff from `modified`.

- The base-ui `Button` has **no `asChild`** — link it with the `render` prop: `<Button render={<Link href={examplesEdit(uuid).url} />}>…</Button>` (see `XBreadcrumbs`/`errors/error.tsx` for the pattern).
- Rendering rich-text (`long_description`) needs `dangerouslySetInnerHTML`; add a `// biome-ignore lint/security/noDangerouslySetInnerHtml: …` directly above the attribute.

## Permissions on the frontend

- `@/lib/permissions` exports `Entity` and `Action` const maps (kept in sync with the PHP enums via `php artisan export:permissions`). Use these instead of string literals.
- `useAbility(Entity.X)` (from `@/hooks/use-ability`) → `{ canCreate, canRead, canUpdate, canDelete, can }`, backed by CASL from `auth.permissions`. Gate buttons/actions with it. The `AbilityProvider` (`@/provider/ability`) must wrap the app (already wired in the root).
- **`useAbility()` fails closed.** With no entity every `can*` is `false`, so forgetting to pass one hides actions rather than offering them to everyone. Use `can(action, entity)` when the entity varies per call.
- **Always pass `entity` to `<XDataTable>`.** It drives the create/edit/delete/bulk/export/reorder gates _and_, via `CellEntityContext`, the inline editable cells (`SwitchCell`, `DateCell`, `SelectCell`, `EditableTextCell` render read-only without the entity's update permission). Omitting it leaves the table ungated.
- **Nav gating goes through `useNavItems()`** (`@/hooks/use-nav-items`), which both `AppSidebar` and the ⌘K palette use, so the two can never disagree. It checks `read.{entity}` exactly — never match on the entity suffix alone, or holding `impersonate.users` would reveal the whole Users management item.
- Client gating is a convenience, never the control. Every gated action must be enforced server-side too; where the server checks a _record_ (not just the entity), surface it as a server-computed boolean on the row and gate with the action's `show` predicate, the way `can_impersonate` does.

## Other hooks (`resources/js/hooks/`)

- `useServerTable()` — URL-param table state (page/perPage/sort/filters/search); used internally by `XDataTable`.
- `useFlashToast()` — renders `Toast::*` flash messages from the server.
- `useTableRefreshing(propKey)` — true while a partial reload of the deferred table prop is in flight.

Import aliases: everything is under `@/components/x/...`, `@/hooks/...`, `@/lib/...`, `@/generated/...`.

Wayfinder outputs to the **custom path** `resources/js/generated` (set in `vite.config.ts`), not the default. The Vite plugin regenerates on `pnpm run dev`/`build`; if you run the CLI directly, pass `php artisan wayfinder:generate --path="resources/js/generated" --with-form` — a bare `wayfinder:generate` creates a duplicate `resources/js/actions` + `resources/js/routes`. See the Wayfinder note in `SKILL.md`.
