import { usePref, writePref } from "@/lib/table-prefs";

export type TableDensity = "comfortable" | "compact";

const DENSITY_KEY = "x:table-density";

const isDensity = (value: unknown): value is TableDensity =>
  value === "comfortable" || value === "compact";

export function useTableDensity(): {
  density: TableDensity;
  setDensity: (density: TableDensity) => void;
} {
  const density = usePref<TableDensity>(DENSITY_KEY, "comfortable", isDensity);

  return {
    density,
    setDensity: (next) => writePref(DENSITY_KEY, next),
  };
}
