import { useMemo } from "react";
import { Action, type Entity } from "@/lib/permissions";
import { useAppAbility } from "@/provider/ability";

/**
 * Convenience wrapper over the CASL ability for a single entity, exposing
 * ready-made `can*` booleans. Reads the memoized ability from `AbilityProvider`.
 *
 * With no `entity` the `can*` booleans are **false**, not true: a caller that
 * forgets to pass one gets a UI that hides actions rather than one that offers
 * every action to everybody. Use the returned `can(action, target)` when the
 * entity is only known per call site.
 */
export function useAbility(entity?: Entity) {
  const ability = useAppAbility();

  return useMemo(() => {
    const check = (action: Action) =>
      entity ? ability.can(action, entity) : false;

    return {
      ability,
      can: (action: Action, target: Entity) => ability.can(action, target),
      canCreate: check(Action.Create),
      canDelete: check(Action.Delete),
      canRead: check(Action.Read),
      canUpdate: check(Action.Update),
    };
  }, [ability, entity]);
}
