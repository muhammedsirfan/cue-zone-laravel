import { rowIdentity } from "./row-identity";
import type { TXDataTableData, XDataTableRow } from "./x-data-table-type";

/** The table data as it will be once the server has deleted `key`'s row. */
export function withoutRow<T extends XDataTableRow>(
  data: TXDataTableData<T>,
  key: string
): TXDataTableData<T> {
  const rows = data.rows.filter((row) => rowIdentity(row) !== key);

  if (rows.length === data.rows.length) {
    return data;
  }

  return {
    ...data,
    meta: { ...data.meta, total: Math.max(0, data.meta.total - 1) },
    rows,
  };
}
