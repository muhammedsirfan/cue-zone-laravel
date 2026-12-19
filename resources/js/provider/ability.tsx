import {
  AbilityProvider as CaslAbilityProvider,
  useAbility as useCaslAbility,
} from "@casl/react";
import { usePage } from "@inertiajs/react";
import { type ReactNode, useMemo } from "react";
import { type AppAbility, defineAbilitiesFor } from "@/lib/ability";
import type { SharedData } from "@/types";

/**
 * Provides the current user's CASL ability, built once from the shared
 * `auth.permissions` prop and rebuilt only when those permissions change.
 * Backs the `<Can>` component and `useAppAbility()` / `useAbility()` hooks.
 */
export function AbilityProvider({ children }: { children: ReactNode }) {
  const { auth } = usePage<SharedData>().props;

  const ability = useMemo(
    () => defineAbilitiesFor(auth?.permissions ?? []),
    [auth?.permissions]
  );

  return <CaslAbilityProvider value={ability}>{children}</CaslAbilityProvider>;
}

/** Raw CASL ability for the current user (must be used within `AbilityProvider`). */
export function useAppAbility(): AppAbility {
  return useCaslAbility<AppAbility>();
}

// For declarative checks, import `Can` from "@casl/react" — it reads this
// provider's ability automatically, e.g. `<Can I="update" a="users">…</Can>`.
