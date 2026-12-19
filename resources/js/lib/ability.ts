import {
  AbilityBuilder,
  createMongoAbility,
  type MongoAbility,
} from "@casl/ability";
import type { Action, Entity } from "@/lib/permissions";

/** The app's CASL ability: `can(action, entity)` typed to our permission enums. */
export type AppAbility = MongoAbility<[Action, Entity]>;

/**
 * Builds a CASL ability from Laravel permission strings like `create.users`.
 */
export function defineAbilitiesFor(permissions: string[]): AppAbility {
  const { can, build } = new AbilityBuilder<AppAbility>(createMongoAbility);

  for (const permission of permissions) {
    const [action, subject] = permission.split(".");
    if (action && subject) {
      can(action as Action, subject as Entity);
    }
  }

  return build();
}
