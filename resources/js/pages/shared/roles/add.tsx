import { usePage } from "@inertiajs/react";
import { FormMode } from "@/components/x/enum";
import { XPage } from "@/components/x/page/x-page";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import RoleFormPage from "./_components/form-page";
import type {
  PermissionAction,
  PermissionGroup,
} from "./_components/permission-matrix";

type PageProps = {
  permissionActions: PermissionAction[];
  permissionGroups: PermissionGroup[];
  userPermissions: string[];
  [key: string]: unknown;
};

export default function AddRole() {
  const { permissionActions, permissionGroups, userPermissions } =
    usePage<PageProps>().props;
  const { roles } = usePanelRoutes();

  return (
    <XPage
      breadcrumbs={[
        { href: roles.index().url, label: "Roles and Permissions" },
        { href: roles.create().url, label: "Create Role" },
      ]}
    >
      <RoleFormPage
        mode={FormMode.CREATE}
        permissionActions={permissionActions}
        permissionGroups={permissionGroups}
        title="Create New Role"
        userPermissions={userPermissions}
      />
    </XPage>
  );
}
