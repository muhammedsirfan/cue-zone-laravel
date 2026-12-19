import { useMemo, useState } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { FormMode } from "@/components/x/enum";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XForm } from "@/components/x/form/x-form";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import { useT } from "@/lib/i18n";
import {
  type PermissionAction,
  type PermissionGroup,
  PermissionMatrix,
} from "./permission-matrix";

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
  uuid: string;
  name: string;
  level: number;
  permissions: Permission[];
  updated_at: string;
  users_count: number;
};

type RoleFormPageProps = {
  /** A built-in role: its name is fixed and only its editable permissions toggle. */
  isBuiltIn?: boolean;
  /** Fixed permissions of a built-in role: shown checked, never toggled. */
  lockedPermissionIds?: number[];
  mode?: FormMode;
  pageData?: Role;
  permissionActions: PermissionAction[];
  permissionGroups: PermissionGroup[];
  /** Permission names the actor holds — de-escalation: cannot grant beyond these. */
  userPermissions: string[];
  title: string;
};

type RoleFormValues = {
  name: string;
  permissions: number[];
};

export default function RoleFormPage({
  title,
  pageData,
  isBuiltIn = false,
  lockedPermissionIds,
  permissionActions,
  permissionGroups,
  userPermissions,
  mode = FormMode.CREATE,
}: RoleFormPageProps) {
  const t = useT();
  const isEdit = mode === FormMode.EDIT;
  const { roles } = usePanelRoutes();
  const [selectedPermissions, setSelectedPermissions] = useState<number[]>(
    pageData?.permissions.map((p) => p.id) || []
  );

  const initialValues: RoleFormValues = {
    name: pageData?.name || "",
    permissions: pageData?.permissions.map((p) => p.id) || [],
  };

  const heldPermissions = useMemo(
    () => new Set(userPermissions),
    [userPermissions]
  );

  /**
   * Permissions this role already has that the current actor cannot grant —
   * their own permissions were reduced, or a higher-ranked user created the
   * role. They are kept in the submission (dropping them would silently revoke
   * privileges nobody asked to revoke) and listed read-only below the matrix so
   * the actor can see why the role holds more than they can edit.
   */
  const lockedPermissions = useMemo(
    () =>
      (pageData?.permissions ?? []).filter(
        (permission) => !heldPermissions.has(permission.name)
      ),
    [pageData?.permissions, heldPermissions]
  );

  return (
    <XForm<RoleFormValues>
      action={
        isEdit ? roles.update(pageData?.uuid ?? "").url : roles.store.url()
      }
      cardClassName="mb-8"
      defaultValues={initialValues}
      method={isEdit ? "put" : "post"}
      title={title || (isEdit ? "Edit Role" : "Create Role")}
      transform={(data) => ({
        ...data,
        permissions: selectedPermissions,
      })}
    >
      <XFormInput
        label="Role Name"
        name="name"
        placeholder="Enter role name (e.g., Manager, Editor)"
        readOnly={isBuiltIn}
        required
        wrapperClassName="col-span-full"
      />

      {isBuiltIn ? (
        <div className="bg-muted/50 text-muted-foreground col-span-full rounded-lg border p-3 text-sm">
          {t("ui.roles.built_in_note")}
        </div>
      ) : null}

      <PermissionMatrix
        actions={permissionActions}
        groups={permissionGroups}
        lockedIds={lockedPermissionIds}
        onChange={setSelectedPermissions}
        selected={selectedPermissions}
      />

      {!isBuiltIn && lockedPermissions.length > 0 && (
        <div className="col-span-full rounded-lg border border-dashed p-3">
          <p className="mb-2 text-sm font-medium">
            Also held (not editable by you)
          </p>
          <p className="text-muted-foreground mb-3 text-sm">
            This role holds permissions outside what you can grant. They are
            kept as-is when you save.
          </p>
          <div className="flex flex-wrap gap-1.5">
            {lockedPermissions.map((permission) => (
              <Badge key={permission.id} variant="secondary">
                {permission.name}
              </Badge>
            ))}
          </div>
        </div>
      )}

      <div className="bg-muted/50 col-span-full rounded-lg border p-3">
        <p className="text-muted-foreground">
          <strong className="text-foreground">Note:</strong> Users assigned to
          this role will inherit all selected permissions. You can only grant
          permissions you hold yourself.
        </p>
      </div>
    </XForm>
  );
}
