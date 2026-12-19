import { router, usePage } from "@inertiajs/react";
import {
  ChevronDown,
  Edit,
  Plus,
  Settings,
  Shield,
  Trash2,
  Users,
} from "lucide-react";
import type { ReactNode } from "react";
import { useState } from "react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from "@/components/shadcn/ui/alert-dialog";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from "@/components/shadcn/ui/collapsible";
import {
  Empty,
  EmptyContent,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from "@/components/shadcn/ui/empty";
import { Separator } from "@/components/shadcn/ui/separator";
import { XPage } from "@/components/x/page/x-page";
import { useAbility } from "@/hooks/use-ability";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import { useT } from "@/lib/i18n";
import { Action, Entity } from "@/lib/permissions";

type Permission = {
  created_at: string;
  guard_name: string;
  id: number;
  name: string;
  updated_at: string;
};

type Role = {
  created_at: string;
  guard_name: string;
  id: number;
  is_built_in?: boolean;
  panel?: string | null;
  uuid: string;
  name: string;
  permissions: Permission[];
  updated_at: string;
  users_count: number;
};

type PageProps = {
  /** Total permissions in the system — the index only renders the number. */
  permissionsCount: number;
  roles: Role[];
  userPermissions: string[];
  [key: string]: unknown;
};

const MAX_VISIBLE_MODULES = 1;

type PermissionGroup = { module: string; actions: string[] };

/**
 * Group a role's `action.entity` permissions by module, e.g.
 * `{ module: "devices", actions: ["read", "update"] }`.
 */
const permissionGroups = (role: Role): PermissionGroup[] => {
  const byModule = new Map<string, string[]>();
  for (const permission of role.permissions) {
    const [action, entity] = permission.name.split(".");
    const module = entity || permission.name;
    const actions = byModule.get(module) ?? [];
    actions.push(entity ? action : permission.name);
    byModule.set(module, actions);
  }
  return [...byModule.entries()].map(([module, actions]) => ({
    actions,
    module,
  }));
};

export default function RolesPermissionsManager() {
  const { permissionsCount, roles } = usePage<PageProps>().props;
  const { roles: rolesRoutes } = usePanelRoutes();
  const ability = useAbility();
  const t = useT();
  const [roleToDelete, setRoleToDelete] = useState<Role | null>(null);

  const totalUsers = roles.reduce((sum, role) => sum + role.users_count, 0);
  const canCreate = ability.can(Action.Create, Entity.Roles);

  const confirmDelete = () => {
    if (!roleToDelete) {
      return;
    }

    router.delete(rolesRoutes.destroy(roleToDelete.uuid).url, {
      onFinish: () => setRoleToDelete(null),
      preserveScroll: true,
    });
  };

  return (
    <XPage
      actions={
        canCreate && (
          <Button onClick={() => router.visit(rolesRoutes.create().url)}>
            <Plus className="h-4 w-4" />
            Create Role
          </Button>
        )
      }
      breadcrumbs={[
        { href: rolesRoutes.index().url, label: "Roles and Permissions" },
      ]}
      description="Manage user roles and their associated permissions"
      heading="Roles & Permissions"
    >
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <StatCard
          hint="Active roles in system"
          icon={<Shield className="text-muted-foreground h-4 w-4" />}
          label="Total Roles"
          value={roles.length}
        />
        <StatCard
          hint="Users with assigned roles"
          icon={<Users className="text-muted-foreground h-4 w-4" />}
          label="Total Users"
          value={totalUsers}
        />
        <StatCard
          hint="Available permissions"
          icon={<Settings className="text-muted-foreground h-4 w-4" />}
          label="Permissions"
          value={permissionsCount}
        />
      </div>

      <Separator className="my-6" />

      {roles.length === 0 ? (
        <Empty className="mt-6 rounded-lg border border-dashed">
          <EmptyHeader>
            <EmptyMedia variant="icon">
              <Shield />
            </EmptyMedia>
            <EmptyTitle>No roles yet</EmptyTitle>
            <EmptyDescription>
              Create your first role to start assigning permissions to users.
            </EmptyDescription>
          </EmptyHeader>
          {canCreate && (
            <EmptyContent>
              <Button onClick={() => router.visit(rolesRoutes.create().url)}>
                <Plus className="h-4 w-4" />
                Create Role
              </Button>
            </EmptyContent>
          )}
        </Empty>
      ) : (
        <div className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          {roles.map((role) => {
            const groups = permissionGroups(role);

            return (
              <Card className="flex flex-col" key={role.id}>
                <CardHeader>
                  <div className="flex items-start justify-between gap-2">
                    <CardTitle className="text-lg capitalize">
                      {role.name}
                      {role.is_built_in ? (
                        <Badge className="ms-2 align-middle" variant="outline">
                          {t("ui.roles.built_in")}
                        </Badge>
                      ) : null}
                      {role.is_built_in && role.panel ? (
                        <Badge
                          className="ms-2 align-middle"
                          variant="secondary"
                        >
                          {role.panel}
                        </Badge>
                      ) : null}
                    </CardTitle>
                    <div className="-me-2 flex shrink-0">
                      {ability.can(Action.Update, Entity.Roles) && (
                        <Button
                          aria-label={`Edit ${role.name}`}
                          onClick={() =>
                            router.visit(rolesRoutes.edit(role.uuid).url)
                          }
                          size="icon"
                          variant="ghost"
                        >
                          <Edit className="h-4 w-4" />
                        </Button>
                      )}
                      {!role.is_built_in &&
                        ability.can(Action.Delete, Entity.Roles) && (
                          <Button
                            aria-label={`Delete ${role.name}`}
                            className="text-muted-foreground hover:text-destructive"
                            onClick={() => setRoleToDelete(role)}
                            size="icon"
                            variant="ghost"
                          >
                            <Trash2 className="h-4 w-4" />
                          </Button>
                        )}
                    </div>
                  </div>
                </CardHeader>
                <CardContent className="mt-auto space-y-4">
                  <div className="flex items-center justify-between text-sm">
                    <span className="text-muted-foreground">
                      Users assigned
                    </span>
                    <Badge variant="secondary">{role.users_count}</Badge>
                  </div>
                  <Separator />
                  <RolePermissions groups={groups} />
                </CardContent>
              </Card>
            );
          })}
        </div>
      )}

      <AlertDialog
        onOpenChange={(open) => {
          if (!open) {
            setRoleToDelete(null);
          }
        }}
        open={roleToDelete !== null}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete role?</AlertDialogTitle>
            <AlertDialogDescription>
              This will permanently delete the{" "}
              <span className="text-foreground font-medium">
                {roleToDelete?.name}
              </span>{" "}
              role. Users assigned to it will lose these permissions. This
              action cannot be undone.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              className="bg-destructive hover:bg-destructive/90 text-white"
              onClick={confirmDelete}
            >
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </XPage>
  );
}

function ModuleRow({ module, actions }: PermissionGroup) {
  return (
    <div className="flex flex-wrap items-center gap-1">
      <span className="text-muted-foreground w-16 shrink-0 text-xs font-medium capitalize">
        {module}
      </span>
      {actions.map((action) => (
        <Badge className="text-xs capitalize" key={action} variant="outline">
          {action}
        </Badge>
      ))}
    </div>
  );
}

function RolePermissions({ groups }: { groups: PermissionGroup[] }) {
  const visible = groups.slice(0, MAX_VISIBLE_MODULES);
  const hidden = groups.slice(MAX_VISIBLE_MODULES);

  return (
    <div className="space-y-2">
      <span className="text-sm font-medium">Permissions</span>
      {groups.length === 0 ? (
        <p className="text-muted-foreground mt-2 text-xs">
          No permissions assigned
        </p>
      ) : (
        <div className="mt-2 space-y-2">
          {visible.map((group) => (
            <ModuleRow key={group.module} {...group} />
          ))}
          {hidden.length > 0 && (
            <Collapsible>
              <CollapsibleContent className="mb-2 space-y-2">
                {hidden.map((group) => (
                  <ModuleRow key={group.module} {...group} />
                ))}
              </CollapsibleContent>
              <CollapsibleTrigger className="group text-muted-foreground hover:text-foreground flex items-center gap-1 text-xs transition-colors">
                <ChevronDown className="h-3.5 w-3.5 transition-transform group-data-panel-open:rotate-180" />
                <span className="group-data-panel-open:hidden">
                  +{hidden.length} more module{hidden.length > 1 ? "s" : ""}
                </span>
                <span className="hidden group-data-panel-open:inline">
                  Show less
                </span>
              </CollapsibleTrigger>
            </Collapsible>
          )}
        </div>
      )}
    </div>
  );
}

function StatCard({
  label,
  value,
  hint,
  icon,
}: {
  label: string;
  value: number;
  hint: string;
  icon: ReactNode;
}) {
  return (
    <Card>
      <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
        <CardTitle className="text-sm font-medium">{label}</CardTitle>
        {icon}
      </CardHeader>
      <CardContent>
        <div className="text-2xl font-bold">{value}</div>
        <p className="text-muted-foreground text-xs">{hint}</p>
      </CardContent>
    </Card>
  );
}
