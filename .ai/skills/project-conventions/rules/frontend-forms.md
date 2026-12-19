# Frontend Forms — the `x/form` system

Contents: Structure; Field components — `resources/js/components/x/form/components/`; Structural helpers; Async dropdowns and tags; Building a custom form (no `XForm`); Sheet forms.

`Example` / `examples` below is a placeholder — substitute your resource name. The **Roles** form (`resources/js/pages/shared/roles/_components/`) is a real example, and **Users** shows the sheet-form variant.

Forms are **declarative**: wrap fields in `<XForm>` and drop in `XForm*` field components. They bind themselves to the form by `name` — no manual `value`/`onChange` wiring. Validation is **server-driven** via Inertia Precognition (routes carry the `precognitive` middleware), so there is **no Zod/Yup schema**; Laravel validation rules are the source of truth and errors render on the fields automatically.

## Structure

- `add.tsx` / `edit.tsx` are thin: they pass `mode` (`FormMode.CREATE` / `FormMode.EDIT` from `@/components/x/enum`) and `pageData` into a shared `_components/form-page.tsx`.
- `form-page.tsx` builds `initialValues` from `pageData`, then renders one `<XForm>`.

```tsx
import { FormMode } from "@/components/x/enum";
import { XForm } from "@/components/x/form/x-form";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import {
  store as examplesStore,
  update as examplesUpdate,
} from "@/generated/routes/examples";

// Hoisted, not inline: a new array every render defeats the memo on XDropdown.
const STATUS_OPTIONS = [
  { value: "1", label: "Active" },
  { value: "0", label: "Inactive" },
];

export default function ExampleForm({
  title,
  pageData,
  mode = FormMode.CREATE,
}: PageFormProps) {
  const isEdit = mode === FormMode.EDIT;
  const initialValues: ExampleFormValues = {
    title: pageData?.title ?? "",
    status: pageData?.status ?? true /* ... */,
  };

  return (
    <XForm<ExampleFormValues>
      action={
        isEdit ? examplesUpdate(pageData?.uuid ?? "").url : examplesStore.url()
      }
      method={isEdit ? "put" : "post"}
      defaultValues={initialValues}
      title={title}
    >
      <XFormInput label="Title" name="title" required />
      <XFormDropdown
        label="Status"
        name="status"
        options={STATUS_OPTIONS}
        required
      />
    </XForm>
  );
}
```

Key points:

- `action` comes from Wayfinder (`@/generated/routes/*`); edit routes take the **uuid**. Never hardcode URLs.
- `method` is `"post"` for create, `"put"` for update (matches `Route::resource`).
- `XForm` renders a shadcn Card with title/description, a responsive 2-col grid, and Submit/Reset buttons. Common props: `action`, `method`, `defaultValues`, `title`, `description`, `submitLabel`, `showReset`, `transform(data)`, `onSuccess`, `className`, `cardClassName`.

## Field components — `resources/js/components/x/form/components/`

All take `name` (dot-path, supports nesting) + optional `label`, `required`, `placeholder`, `disabled`, and `wrapperClassName` (e.g. `col-span-full` to span the grid). Pick the component by data type:

| Component | Use for |
| --- | --- |
| `XFormInput` | text / number / email / tel / url / search (`type` prop). Forwards the native input attributes that matter — `autoComplete` (set it on address and payment fields), `maxLength`, `readOnly`, `min`/`max`/`step`, `inputMode` |
| `XFormTextArea` | multi-line text (`showCharCount`, `maxLength`) |
| `XFormPassword` | **any password field** (show/hide toggle) — use this, not `XFormInput type="password"` |
| `XFormDropdown` | single or `multiple` select; static `options` or async via `url`/`onLoad`/`transform`. For an **async edit form** where the selected `value` differs from its label, pass `initialOptions={[{ value, label }]}` so the trigger shows the label before the options load (not needed when value === label) |
| `XFormCheckBox` / `XFormSwitch` | boolean |
| `XFormDatePicker` | date; `mode="single" | "range"`; calendar has quick-pick presets (Today, Last 7 days, …) |
| `XFormTimePicker` | 12-hour AM/PM picker (side-by-side hour/minute/period selects + presets), value stored as 24-hour `HH:MM`; `minuteStep` (default 5) |
| `XFormPhone` | phone code + number (`namePhoneCode`, `namePhoneNumber`) |
| `XFormTags` | tag input with autocomplete (`options` static or async) |
| `XFormFileInput` | **direct/async uploads**: files POST to `/internal/upload` on select and the form submits the returned `file_token` (not a raw File). Pass `uploadType` (a `config/uploads.php` key, e.g. "avatar", "document") for server-side validation + the permanent folder. Drag-and-drop shadcn attachment UI (thumbnail previews, upload/error states, view/remove); `fileType={[FileType.IMAGE, FileType.VIDEO]}`, `multiple`, `maxFiles`, `size` ("default"/"sm"/"xs"). See `backend-crud.md` → Direct/temporary uploads |
| `XFormEditor` | rich text (Tiptap). Inserted images upload to `/internal/upload` on select (no base64) and embed the temp URL; the server promotes them on submit via `FileHelper::promoteImagesInHtml`, which also sanitizes the body. `uploadType` sets the context (default "editor") |
| `XFormRepeater` | array-of-objects; `children={(index) => <XFormInput name={`items.${index}.name`} />}`. `keyboard` adds row shortcuts; `pasteColumns={["name", "qty"]}` fills rows from pasted spreadsheet cells |
| `XFormCheckboxGroup` | **multi-select as checkboxes** bound to an array. Same prop shape as `XFormRadioGroup` (`options` with `label`/`value`/`description`/`disabled`), plus `columns={1 | 2 | 3 | 4}` |
| `XFormToggleGroup` | segmented control for a handful of visible options (a view mode, a status). `multiple` stores an array; `joined` (default) renders one bar |
| `XFormSlug` | URL slug that follows another field — `from="title"`. Stops following once edited by hand, and starts locked when the record already has one, so a published URL does not move because a typo was fixed |
| `XFormMoney` | amount with a currency addon, grouped thousands and fixed `precision`. Stores a plain number; convert to minor units in the form's `transform`, not in the field |
| `XFormRating` | star rating; a real radio group, so arrow keys and screen readers work. `max`, `clearable` |
| `XFormKeyValue` | key/value rows for metadata or settings. Stores `[{ key, value }]`, not a keyed object — an object cannot hold a half-typed or duplicate key while the user edits |
| `XFormOtp` | one-time code; validates once every slot is filled |
| `XFormColorPicker` | hex colour with a full picker popover (saturation, hue, eyedropper). `alpha` widens the stored value from `#rrggbb` to `#rrggbbaa` — match the server rule to whichever you pick |
| `XFormSlider` | number, or a `[from, to]` pair with `range`. Validates when the drag settles, not per pixel |
| `XFormHidden` | a value the user never edits but the server needs (a parent id, a tenant) |

> Always open the actual component file to confirm the exact prop names/types before using an uncommon prop — the table above lists the common ones, not the full signature.

## Structural helpers

These wrap fields rather than binding one themselves:

- **`XFormSection`** — a titled group inside the form's grid.
- **`XFormErrorSummary`** — the "N problems need your attention" block, each entry linking to its field. `scrollToFirstError` already focuses the first invalid control on a failed submit, but gives no sense of how many problems there are; on a long form that is the difference between fixing one error at a time and seeing the whole set. Renders nothing while the form is valid, so it can sit unconditionally at the top. Pass `labels` to name fields more prettily than the humanised path.
- **`XFormAutosave` / `XFormDraftNotice`** — opt-in server-side drafts for a create page. Render `<XFormAutosave formKey="things.create" exclude={["image"]} />` in `actions` (or inside a custom `footer`, which replaces `actions`) and `<XFormDraftNotice draft={draft} formKey="things.create" noun="thing" />` as the first child. The controller uses `ResumesDrafts`: `draftFor($request, 'things.create')` in `create()` as the `draft` prop and `forgetDraft(...)` in `store()`. List upload fields in `exclude`; passwords are always dropped. Create pages only.
- **`XFormConditional`** — `when={(data) => …}` shows a block only when the data satisfies it. Pass `clear={["a","b"]}` with the field names inside, so their server errors are dropped when hidden; otherwise the form reports errors against fields nobody can see. Note the payload keeps whatever hidden fields last held — clearing _values_ is the server's job, or the form's `transform`.
- **`XFormStepper`** — splits a long form into steps, each carrying `names`. Advancing validates exactly those names through Precognition, so a mistake surfaces on the step that owns it. Steps stay mounted and hidden so stepping back keeps uncommitted control state. It renders its own Next/Back and the final submit, so pass `footer={null}` to `XForm`.

## Async dropdowns and tags

`XFormDropdown` and `XFormTags` accept static `options`, or `url`/`onLoad` for server-driven search with infinite-scroll pagination. Both share `use-async-options.ts`, which cancels superseded requests and surfaces a failure as an error row with a **Retry** button rather than as "No results found".

- `initialOptions={[{ value, label }]}` on an edit form whose selected value differs from its label, so the trigger reads correctly before the options load.
- `onCreate` adds an "Add …" row when the search matches nothing — persist server-side there if the new value needs to outlive the form.
- `clearable` puts an explicit clear button on a single select.
- **Hoist `options` arrays to module constants.** An inline array literal allocates a new prop every render and defeats the `React.memo` that keeps big forms cheap.

**Password fields** always use the show/hide-toggle input, never a bare `type="password"`. Inside an `XForm`/`XFormSheet` use `XFormPassword` (form-bound). Outside a form context — e.g. a raw Inertia `<Form>` like the login / change-password pages — use the standalone `XPassword` (`@/components/x/components/x-password`): pass `value`/`onChange` for controlled use, or omit both for an **uncontrolled** input (relies on `name`/`defaultValue`/`ref`, so Inertia `<Form>` reset and focus-on-error keep working).

## Building a custom form (no `XForm`)

If you need form UI outside the `XForm` provider, use the **controlled** primitives in `resources/js/components/x/components/` (`XInputBox`, `XDropdown`, `XSwitch`, `XDatePicker`, `XTimePicker`, `XFileUploader`, `XTiptapEditor`, `XField` wrapper, etc.) — each takes `value` + `onChange`. Or bind manually with the hooks:

- `useXForm()` → the Inertia precognitive form (`data`, `setData`, `errors`, `validate`, `submit`, `processing`).
- `useXField<T>(name)` → `{ value, setValue, error, validate, processing }` for one field (supports nested paths).

## Sheet forms

For a small create/edit form (see Users, which has no dedicated pages): `useXFormSheet<T>()` → `{ sheet, openSheet(values?), closeSheet, values }`. Pass `sheet` to `<XFormSheet action=... sheet={sheet} size="md">` and call `openSheet(values)` to open. `size` is `sm | md | lg | xl | full`. The sheet opens from the right on desktop and from the bottom on mobile. Same `XForm*` fields inside.

Use a page instead once the form needs sections, uploads, an editor, a repeater or a matrix. A page form's actions portal into the `XPage` header (`inPageHeader`); a dirty form is guarded by `useNavigationGuard`, and ⌘/Ctrl+S submits.
