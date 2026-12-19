# App shell, pages and error states

The chrome every authenticated page sits inside: layout, sidebar, breadcrumbs, command palette, toasts, and what the user sees when something goes wrong.

Nav configuration itself is `.ai/rules/config.md` — read it before gating an item, because `useNavItems` fails closed in a way that is easy to misread.

## Layouts

| Layout | For |
| --- | --- |
| `layouts/app-layout.tsx` → `app/app-sidebar-layout.tsx` | every authenticated page |
| `layouts/auth-layout.tsx` → `auth/auth-simple-layout.tsx` | login, reset, confirm |
| `layouts/settings/layout.tsx` | the settings section, **persistent** |

The settings layout never remounts across settings navigations, so `{children}` is keyed by `page.component` to make each page fade in. Nav items stagger with a sliding `layoutId` pill. Copy that pattern for any persistent-layout section.

## Every page uses `XPage`

```tsx
<XPage
  heading="Examples"
  description="Everything this project tracks."
  breadcrumbs={[{ label: "Examples" }]}
  actions={<Button>New</Button>}
>
  …
</XPage>
```

It owns `<Head title>`, breadcrumbs, the optional heading/description/actions row, and the fade-rise entrance every page gets for free. The header block renders only when `heading` or `actions` is passed, so a page managing its own header is unaffected.

The document title falls back through `title` → `heading` → the last breadcrumb, so usually you set none of them explicitly.

## Page header

`XPage` has a sticky header with `back` (string or `false`), `badges`, `actions` and `description`, plus `icon` and `meta` for a record page.

Record pages compose `XRecordPage` (`lead`, `footer`, `railAfterTabs`) from `XRecordSection`, `XFact`/`XFactList`/`XFactGrid`, `XMetricStrip`, `XProgress` and `XActivityTimeline`. Long activity lists send `AuditTrail::paged()` or `PagedActivity` and render with `paged` on the timeline, so `XLoadMore` appends pages.

Forms and tables portal their buttons into the header's actions slot.

Nav items in `config/nav.ts` and `lib/foundation-nav.ts` store translation keys (`ui.nav.*`) in `title`, `group` and `createLabel`. `useNavItems` resolves them with `useT()`, so the sidebar, the ⌘K palette and its search all see the displayed text. A plain string with no key behind it shows as written.

Breadcrumbs follow the navigation trail (`useNavigationTrail`, `lib/navigation-trail.ts`), so a record opened from another list shows that list as its parent.

The palette resets the trail.

## Sidebar logo

`AppLogo` shows `AppSettings.menu.logo`. Set `menu.collapsedLogo` (`{ path, className }`) to a logo mark and the collapsed icon rail shows it instead of the full logo squeezed to fit; both render and CSS (`group-data-[collapsible=icon]`) picks one, so nothing re-renders. Unset, nothing changes.

## Command palette

`app-header-search.tsx`, bound to `mod+k`. It renders **the same `useNavItems()` list the sidebar does**, which is the point: the palette can never offer a destination the sidebar hides. Do not build it a separate item list.

## Record search — ⌘K and the command palette

The command palette searches across record types (Users, Products, etc.) behind `mod+k`. A record type joins it by implementing `App\Contracts\SearchSource` — `label()`, `entity()`, `query()`, `present()` — and registering it in `config/project/search.php`, which is appended to the foundation's `config/search.php` at boot, so a project never edits the foundation's file. This is the demo's Products source, verbatim:

```php
// app/Support/Search/Demo/ProductsSearchSource.php
final class ProductsSearchSource implements SearchSource
{
    public function label(): string
    {
        return 'Products';
    }

    public function entity(): Entity
    {
        return ProjectEntity::Products;
    }

    public function query(User $user, string $term): Builder
    {
        return Like::apply(Product::query(), ['name', 'type'], $term)->orderBy('name');
    }

    public function present(Model $record, User $user): array
    {
        return [
            'label' => $record->name,
            'description' => $record->category,
            'url' => route($user->panelRouteName('products.show'), $record),
        ];
    }
}

// config/project/search.php — register it
return ['sources' => [ProductsSearchSource::class]];
```

- `label()` is the group heading in the palette; `entity()` names the permission that gates the whole source.
- `query()` is what the term matches — scope it however the rest of the app scopes that entity, and order it, because the controller takes only the first few rows. `Like::apply()` treats the term literally and ORs the columns.
- `present()` links to **the record's own page** when it has one: build it with `panelRouteName()` and the model (bound by uuid). A record with no show page (the foundation's users) links to its index filtered to it, as `UsersSearchSource` does.

The controller gates each source on its entity's read permission before showing results.

The starter's own sources live in `app/Support/Search/Sources/` (Users); a project's own go under its own namespace and are listed in `config/project/search.php`.

## Breakpoints and responsive layouts

Two breakpoints shape the layout, and only these two:
- **Below `md`** — phone. Single column, and there is **no docked sidebar**: `Sidebar` renders inside a sheet (toggled by the header trigger) instead of the persistent rail.
- **`md` and up** — tablet. `md:` classes apply (multi-column and wider layouts become available), but the sidebar still collapses into the sheet until `lg`.
- **`lg` and up** — desktop. The sidebar docks as the persistent rail.

The sidebar's split is the one that matters most: it is decided in `SidebarProvider` by `useIsMobile()` (`components/shadcn/ui/sidebar.tsx`), and that hook's default is the `lg` point — so docked means `lg`, not `md`.

Use `md` for phone-vs-tablet switches and `lg` for the docked sidebar. See `.ai/rules/js.md` for the convention.

## Mobile detection

`useIsMobile(breakpoint)` reports whether the viewport is below `breakpoint`. Called with no argument it uses the `lg` point, which is exactly the sidebar's dock threshold, so `!useIsMobile()` reads as "is the sidebar docked". Pass the `md` point for "is this a phone":

```ts
const isPhone = useIsMobile(768); // below md — "is this a phone"
const hasSidebar = !useIsMobile(); // at or above lg — "is the sidebar docked"
```

## Touch targets

Add `pointer-coarse:min-h-11 pointer-coarse:min-w-11` to interactive elements on touch devices. The `pointer-coarse:` variant is defined in `app.css` and targets `@media (pointer: coarse)`. Data table cards already apply it to checkbox, drag handle and action buttons.

## Page header on phones

The `XPage` header is sticky and carries the back button, the heading and the page's actions. Two things change on a phone, in this order (`x-page.tsx`):

- **Below `md`** the full breadcrumb row above the header is hidden, and a **compact** breadcrumb inside the header takes its place — so a phone still reads "where am I" without a second full-width row.
- **Once scrolled** (`isCompact = isMobile && scrolled`) the compact breadcrumb hides too and the heading drops to a smaller size, leaving the back button, a small title and the actions. Scrolling a long record back down leaves the shortest useful bar.

## Toasts

Server side, always `Toast::` — never a hand-rolled `Inertia::flash('toast', …)`:

```php
Toast::success('Example created successfully.');
Toast::error('That did not work.', ['label' => 'Retry', 'url' => $url]);
```

`use-flash-toast` consumes it; `toast-bridge.tsx` mounts the renderer. Flash a toast and redirect to the panel-prefixed `*.index` route after every write.

`use-transport-toast` covers the tail that never reaches a page's error bag: `networkError` (the request never completed) and `httpException` (the response was not valid Inertia). Network errors collapse onto one toast id so a burst does not stack. Neither listener returns `false`, so Inertia's own handling still runs.

## Shared props

`HandleInertiaRequests::share()` gives every page `name`, `auth.user`, `auth.permissions`, `auth.roles`, `auth.panel`, `impersonate` and `sidebarOpen`. All the user-dependent entries are **closures**, so they are only evaluated when a page actually reads them.

`shareOnce()` is for values that never change within a visit — currently the DataTable page-size defaults. Put anything static there rather than in `share()`.

## Error pages

Three separate mechanisms, and they cover different failures:

| Failure | Handled by | Result |
| --- | --- | --- |
| 403 / 404 / 500 / 503 | `FoundationServiceProvider::configureInertia()` | `pages/errors/error.tsx` |
| 419 (expired session / CSRF) | `bootstrap/app.php` `respond()` | redirect back + warning toast |
| network / non-Inertia response | `use-transport-toast` | toast |

**In `local` and `testing` the styled pages are deliberately skipped** so Inertia's error modal — with the real stack trace — still shows. If you are checking the error page renders, you have to look at a non-local environment or the Pest assertion, not your dev browser.

A 419 is not a valid Inertia response, which is why it redirects rather than rendering: returning an error page there would break the SPA navigation.

`errors/error.tsx` maps 403/404/500/503 to copy and falls back for anything else, so a new status code degrades rather than rendering blank.

## Known gotchas

- **The command palette and sidebar must share `useNavItems()`.** A separate list drifts, and the drift shows up as a palette entry that 403s.
- **`useNavItems` fails closed** — an item with no `permission` is shown to nobody, and `action` defaults to `read`, which is wrong for Dashboard and Settings (they declare only `access`). See `.ai/rules/config.md`.
- **Nav gating is an affordance, not a control.** The server-side gate on the route is the real one.
- **Styled error pages do not render locally.** That is deliberate, not a bug.
- **Add to `shareOnce()`, not `share()`**, for anything constant — `share()` runs on every response.
- **`sidebar_state`, `appearance` and `viewer_timezone` cookies are unencrypted** by necessity; see `rules/auth-and-settings.md`.
