import type { XDataTableRow } from "./x-data-table-type";

/** The row's uuid, or its id when it has no uuid. */
export function rowIdentity(row: XDataTableRow): string {
  const { id, uuid } = row as { id?: string | number; uuid?: string };

  return String(uuid ?? id);
}
