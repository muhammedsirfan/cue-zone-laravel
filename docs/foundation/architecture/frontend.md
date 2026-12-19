# Frontend architecture

How the React half fits together. For the component conventions — `XForm`, `XDataTable`, `XPage` and the rest — see `.ai/skills/project-conventions/`.

## Configuration

`resources/js/config/` is the project's, and is the only place branding and navigation are declared:

| File               | Holds                                                   |
| ------------------ | ------------------------------------------------------- |
| `config/app.ts`    | `AppSettings`: title, theme colour, logos               |
| `config/nav.ts`    | `Configs.navByPanel`: the sidebar and command palette   |
| `config/panels.ts` | `panelRoutes`: which Wayfinder module serves each panel |

The foundation's own navigation entries come from `@/lib/foundation-nav`, which exports them as groups (`dashboard`, `engagement`, `accessControl`, `settings`) rather than one array. A project spreads them into its own list and interleaves its items, so the starter's entries stay in one place instead of being copied by hand.

## Panels

Pages shared across panels — roles, users, the dashboard — render one component and pick their routes at runtime through `usePanelRoutes()`, which reads `config/panels.ts` and falls back to the default panel. Adding a panel is an entry in that file, not a branch inside a hook.

`PanelRoutes` is derived from the admin route modules, because admin is the panel the foundation guarantees. A new panel missing one of those routes fails to typecheck in config rather than at runtime.

## Permissions

`resources/js/lib/permissions.ts` is **generated** by `php artisan export:permissions` from the entity, action and panel enums. Never edit it. It exports `Entity`, `Action` and `Panel` as const maps; `useAbility()` and CASL gate the UI on them, and nav items carry a `permission` so the sidebar and the ⌘K palette filter identically.

## Routes

Wayfinder generates typed route helpers into `resources/js/generated`, a non-default path set in `vite.config.ts`. Import from `@/generated/routes/*` and `@/generated/actions/*`; never hardcode a URL. The Vite plugin regenerates on dev and build, so there is usually nothing to run.

If you must run the CLI, pass the path or it writes a duplicate tree to the default location:

```bash
php artisan wayfinder:generate --path="resources/js/generated" --with-form
```

## Layouts

`app.tsx` resolves a layout by page-name prefix: `auth/` gets the auth layout, `settings/` gets the app layout wrapped in the settings layout, everything else gets the app layout. Adding a page under an existing prefix needs no wiring.

## Forms

Forms are declarative and **server-validated**. Wrap fields in `<XForm>` and drop in `XForm*` components; they bind themselves by `name`, so there is no manual `value`/`onChange` wiring and no client-side schema. Validation runs through Inertia Precognition against the real Laravel rules, so the rules are defined once, on the server.

```tsx
const STATUS_OPTIONS = [
  { value: "draft", label: "Draft" },
  { value: "live", label: "Live" },
];

<XForm
  action={products.store.url()}
  defaultValues={initialValues}
  method="post"
  title="New product"
>
  <XFormInput label="Title" name="title" required />
  <XFormSlug from="title" name="slug" />
  <XFormDropdown label="Status" name="status" options={STATUS_OPTIONS} />
  <XFormMoney label="Price" name="price" />
  <XFormFileInput name="image" uploadType="products" />
</XForm>;
```

Each field ships twice: a **controlled standalone** in `resources/js/components/x/components/` (`XInputBox`, `XDropdown`, `XDatePicker`, `XFileUploader`, …) that takes `value`/`onChange`/`error` and works outside any form, and a **form-bound wrapper** in `resources/js/components/x/form/components/` that binds it to the form by name. Use the wrapper inside `<XForm>`/`<XFormSheet>`, and the standalone anywhere else.

**What's available:** text, textarea, password, OTP, phone, number/money, checkbox, checkbox group, switch, radio group, toggle group, slider (single or range), rating, colour picker, date, time, date-time, tags, searchable dropdown (single/multi, static or async with pagination and inline create), file upload, rich text, slug, repeater, key/value, plus the structural helpers `XFormSection`, `XFormErrorSummary`, `XFormConditional` and `XFormStepper`.

Two things worth knowing before extending it:

- Adding a field means three pieces — the standalone control, the form wrapper, and an entry in `field-contract.test.tsx`, which is what enforces that a control's `aria-describedby` actually points at the error node it renders.
- Hoist `options` arrays to module constants. Every field re-renders on every keystroke (one shared context), and what keeps that cheap is `React.memo` on the expensive controls — an inline array literal allocates a new prop each render and defeats it.

Full guides: [`.ai/skills/project-conventions/rules/frontend-forms.md`](.ai/skills/project-conventions/rules/frontend-forms.md) for usage, [`.ai/rules/form.md`](.ai/rules/form.md) for the constraints and traps.
