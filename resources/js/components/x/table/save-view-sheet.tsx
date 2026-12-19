import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import {
  XFormSheet,
  type XFormSheetState,
} from "@/components/x/form/x-form-sheet";
import { store, update } from "@/generated/routes/table-views";
import type { SavedViewState } from "./x-data-table-type";

/** `uuid` is set when renaming a view, and absent when saving a new one. */
export type SaveViewValues = {
  uuid?: string;
  name: string;
  is_shared: boolean;
};

type SaveViewSheetProps = {
  sheet: XFormSheetState<SaveViewValues>;
  state: SavedViewState;
  tableKey: string;
};

export function SaveViewSheet({ sheet, state, tableKey }: SaveViewSheetProps) {
  const uuid = sheet.values?.uuid;

  return (
    <XFormSheet<SaveViewValues>
      action={uuid ? update(uuid).url : store.url()}
      description="Filters, tab, sort, page size and columns."
      method={uuid ? "patch" : "post"}
      preserveScroll
      sheet={sheet}
      size="sm"
      submitLabel="Save"
      title={uuid ? "Rename view" : "Save view"}
      transform={({ is_shared, name }) =>
        uuid
          ? { is_shared, name }
          : { is_shared, name, state, table_key: tableKey }
      }
    >
      <XFormInput
        autoComplete="off"
        label="Name"
        maxLength={60}
        name="name"
        placeholder="Active, cheap first"
        required
      />
      <XFormSwitch
        description="Everyone in this panel can apply it."
        label="Share"
        name="is_shared"
      />
    </XFormSheet>
  );
}
