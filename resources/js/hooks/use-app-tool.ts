import { usePage } from "@inertiajs/react";
import {
  useWebMCP,
  type WebMCPOptions,
  type WebMCPState,
} from "use-webmcp-tool";
import type { Action, Entity } from "@/lib/permissions";
import { isWebMcpEnabled } from "@/lib/webmcp";
import { useAppAbility } from "@/provider/ability";
import type { SharedData } from "@/types";

export type AppToolPermission =
  | { action: Action; entity: Entity }
  | "authenticated";

export type AppToolOptions<Args, Result> = Omit<
  WebMCPOptions<Args, Result>,
  "enabled"
> & {
  /** Required so a forgotten gate is a type error, not a tool for everyone. */
  permission: AppToolPermission;
  enabled?: boolean;
};

/**
 * Registers a WebMCP tool for the browser's agent, only while the feature flag
 * is on, a user is signed in, and the CASL ability allows it. The server still
 * authorizes every request the tool makes.
 */
export function useAppTool<Args = Record<string, unknown>, Result = unknown>({
  permission,
  enabled = true,
  ...options
}: AppToolOptions<Args, Result>): WebMCPState {
  const ability = useAppAbility();
  const { auth } = usePage<SharedData>().props;

  const isPermitted =
    permission === "authenticated" ||
    ability.can(permission.action, permission.entity);

  return useWebMCP<Args, Result>({
    ...options,
    enabled: enabled && isWebMcpEnabled() && Boolean(auth?.user) && isPermitted,
  });
}
