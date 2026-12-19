import { FormMode } from "@/components/x/enum";
import { XPage } from "@/components/x/page/x-page";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import RoleFormPage from "./_components/form-page";
import type {
  PermissionAction,
  PermissionGroup,
} from "./_components/permission-matrix";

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

type PageProps = {
  builtIn: boolean;
  permissionActions: PermissionAction[];
  permissionGroups: PermissionGroup[];
  lockedPermissionIds: number[];
  role: Role;
  userPermissions: string[];
  [key: string]: unknown;
};

export default function EditRole({
  builtIn,
  permissionActions,
  lockedPermissionIds,
  permissionGroups,
  role,
  userPermissions,
}: PageProps) {
  const { roles } = usePanelRoutes();

  return (
    <XPage
      breadcrumbs={[
        { href: roles.index().url, label: "Roles and Permissions" },
        { href: roles.edit(role.uuid).url, label: "Edit Role" },
      ]}
    >
      <RoleFormPage
        isBuiltIn={builtIn}
        lockedPermissionIds={lockedPermissionIds}
        mode={FormMode.EDIT}
        pageData={role}
        permissionActions={permissionActions}
        permissionGroups={permissionGroups}
        title={`Edit Role: ${role.name}`}
        userPermissions={userPermissions}
      />
    </XPage>
  );
}
