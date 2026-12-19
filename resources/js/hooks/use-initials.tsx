import { useCallback } from "react";

export type GetInitialsFn = (fullName: string) => string;

const WHITESPACE = /\s+/u;

function getInitial(name: string): string {
  return Array.from(name)[0] ?? "";
}

export function useInitials(): GetInitialsFn {
  return useCallback((fullName: string): string => {
    const names = fullName.trim().split(WHITESPACE).filter(Boolean);

    if (names.length === 0) {
      return "";
    }

    if (names.length === 1) {
      return getInitial(names[0]).toUpperCase();
    }

    const firstInitial = getInitial(names[0]);
    const lastInitial = getInitial(names.at(-1) ?? "");

    return `${firstInitial}${lastInitial}`.toUpperCase();
  }, []);
}
