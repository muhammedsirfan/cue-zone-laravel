import { router } from "@inertiajs/react";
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
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { destroy, store, update } from "@/generated/routes/vendor/roles";

type Option = { label: string; value: string };
type Permission = { key: string; label: string; scopes: Option[] };
type Limit = { used: number; max: number | null };

type Role = {
  uuid: string;
  name: string;
  description: string | null;
  permissions: Record<string, string>;
  staff_count: number;
};

type RoleValues = {
  uuid?: string;
  name: string;
  description: string;
  permissions: Record<string, unknown>;
};

type Props = { roles: Role[]; matrix: Permission[]; limit: Limit };

export default function Roles({ roles, matrix, limit }: Props) {
  const { openSheet, sheet } = useXFormSheet<RoleValues>();
  const [deleting, setDeleting] = useState<Role | null>(null);
  const editing = sheet.values?.uuid;
  const full = limit.max !== null && limit.used >= limit.max;
  const scopeLabel = (permission: Permission, value: string) =>
    permission.scopes.find((scope) => scope.value === value)?.label ?? "No";

  // Field names like "permissions.tickets.view" are read as nested paths, so the form needs nested values.
  const formPermissions = (flat: Record<string, string> = {}) => {
    const nested: Record<string, unknown> = {};
    for (const { key } of matrix) {
      const [group, action] = key.split(".");
      const value = flat[key] ?? "none";
      if (action === undefined) {
        nested[group] = value;
      } else {
        nested[group] = {
          ...(nested[group] as Record<string, string> | undefined),
          [action]: value,
        };
      }
    }
    return nested;
  };

  const blank = (): RoleValues => ({
    description: "",
    name: "",
    permissions: formPermissions(),
  });

  return (
    <XPage
      actions={
        <Button disabled={full} onClick={() => openSheet(blank())}>
          Add role
        </Button>
      }
      breadcrumbs={[{ label: "Roles" }]}
      description={`What each kind of staff member may do. ${limit.used}${limit.max === null ? "" : ` of ${limit.max}`} roles used on your plan.`}
    >
      <XFormSheet
        action={editing ? update.url(editing) : store.url()}
        method={editing ? "put" : "post"}
        sheet={sheet}
        size="lg"
        title={editing ? "Edit role" : "Add role"}
      >
        <XFormInput label="Role name" name="name" required />
        <XFormTextArea
          label="Description"
          name="description"
          wrapperClassName="col-span-full"
        />
        {matrix.map((permission) => (
          <XFormDropdown
            key={permission.key}
            label={permission.label}
            name={`permissions.${permission.key}`}
            options={permission.scopes}
            required
          />
        ))}
      </XFormSheet>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {roles.map((role) => (
          <Card key={role.uuid}>
            <CardContent className="flex flex-col gap-3">
              <div className="flex items-start justify-between gap-2">
                <div>
                  <p className="font-medium">{role.name}</p>
                  <p className="text-muted-foreground text-sm">
                    {role.description ?? "—"}
                  </p>
                </div>
                <Badge variant="secondary">{role.staff_count} staff</Badge>
              </div>
              <ul className="space-y-1 text-sm">
                {matrix.map((permission) => (
                  <li
                    className="flex justify-between gap-2"
                    key={permission.key}
                  >
                    <span className="text-muted-foreground">
                      {permission.label}
                    </span>
                    <span>
                      {scopeLabel(
                        permission,
                        role.permissions[permission.key] ?? "none"
                      )}
                    </span>
                  </li>
                ))}
              </ul>
              <div className="flex gap-2">
                <Button
                  onClick={() =>
                    openSheet({
                      description: role.description ?? "",
                      name: role.name,
                      permissions: formPermissions(role.permissions),
                      uuid: role.uuid,
                    })
                  }
                  size="sm"
                  variant="outline"
                >
                  Edit
                </Button>
                <Button
                  disabled={role.staff_count > 0}
                  onClick={() => setDeleting(role)}
                  size="sm"
                  variant="ghost"
                >
                  Delete
                </Button>
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      <AlertDialog
        onOpenChange={(open) => !open && setDeleting(null)}
        open={deleting !== null}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Delete {deleting?.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              This cannot be undone.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={() =>
                deleting &&
                router.delete(destroy.url(deleting.uuid), {
                  onFinish: () => setDeleting(null),
                })
              }
            >
              Delete
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </XPage>
  );
}
