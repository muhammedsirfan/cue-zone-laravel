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
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormPassword } from "@/components/x/form/components/x-form-password";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { destroy, store, update } from "@/generated/routes/vendor/staff";

type Option = { label: string; value: string };

type Member = {
  uuid: string;
  name: string;
  email: string;
  status: number;
  is_admin: boolean;
  role: string | null;
  vendor_role_id: string | null;
  job_title: string | null;
  phone: string | null;
};

type StaffValues = {
  uuid?: string;
  name: string;
  email: string;
  password: string;
  vendor_role_id: string;
  job_title: string;
  phone: string;
  status: boolean;
};

type Props = {
  staff: Member[];
  roles: Option[];
  limit: { used: number; max: number | null };
};

export default function Staff({ staff, roles, limit }: Props) {
  const { openSheet, sheet } = useXFormSheet<StaffValues>();
  const [removing, setRemoving] = useState<Member | null>(null);
  const editing = sheet.values?.uuid;
  const full = limit.max !== null && limit.used >= limit.max;

  return (
    <XPage
      actions={
        <Button
          disabled={full || roles.length === 0}
          onClick={() =>
            openSheet({
              email: "",
              job_title: "",
              name: "",
              password: "",
              phone: "",
              status: true,
              vendor_role_id: "",
            })
          }
        >
          Add staff
        </Button>
      }
      breadcrumbs={[{ label: "Staff" }]}
      description={`${limit.used}${limit.max === null ? "" : ` of ${limit.max}`} users on your plan.${roles.length === 0 ? " Add a role first." : ""}`}
    >
      <XFormSheet
        action={editing ? update.url(editing) : store.url()}
        method={editing ? "put" : "post"}
        sheet={sheet}
        title={editing ? "Edit staff member" : "Add staff member"}
      >
        <XFormInput label="Name" name="name" required />
        <XFormInput
          autoComplete="off"
          label="Email (sign-in)"
          name="email"
          required
          type="email"
        />
        <XFormPassword
          autoComplete="new-password"
          description={
            editing ? "Leave empty to keep the current password." : undefined
          }
          generate
          label="Password"
          name="password"
          required={!editing}
        />
        <XFormDropdown
          label="Role"
          name="vendor_role_id"
          options={roles}
          required
        />
        <XFormInput label="Job title" name="job_title" />
        <XFormInput label="Phone" name="phone" />
        <XFormSwitch label="Can sign in" name="status" />
      </XFormSheet>

      <div className="rounded-lg border">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Name</TableHead>
              <TableHead>Email</TableHead>
              <TableHead>Role</TableHead>
              <TableHead>Status</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {staff.map((member) => (
              <TableRow key={member.uuid}>
                <TableCell>
                  <p className="font-medium">{member.name}</p>
                  <p className="text-muted-foreground text-xs">
                    {member.job_title}
                  </p>
                </TableCell>
                <TableCell>{member.email}</TableCell>
                <TableCell>
                  {member.is_admin ? (
                    <Badge>Vendor Admin</Badge>
                  ) : (
                    (member.role ?? "—")
                  )}
                </TableCell>
                <TableCell>
                  <Badge
                    variant={member.status === 1 ? "secondary" : "outline"}
                  >
                    {member.status === 1 ? "Active" : "Disabled"}
                  </Badge>
                </TableCell>
                <TableCell className="text-end">
                  {!member.is_admin && (
                    <div className="flex justify-end gap-2">
                      <Button
                        onClick={() =>
                          openSheet({
                            email: member.email,
                            job_title: member.job_title ?? "",
                            name: member.name,
                            password: "",
                            phone: member.phone ?? "",
                            status: member.status === 1,
                            uuid: member.uuid,
                            vendor_role_id: member.vendor_role_id ?? "",
                          })
                        }
                        size="sm"
                        variant="outline"
                      >
                        Edit
                      </Button>
                      <Button
                        onClick={() => setRemoving(member)}
                        size="sm"
                        variant="ghost"
                      >
                        Remove
                      </Button>
                    </div>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </div>

      <AlertDialog
        onOpenChange={(open) => !open && setRemoving(null)}
        open={removing !== null}
      >
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle>Remove {removing?.name}?</AlertDialogTitle>
            <AlertDialogDescription>
              They can no longer sign in. Tickets they worked on keep their
              history.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Cancel</AlertDialogCancel>
            <AlertDialogAction
              onClick={() =>
                removing &&
                router.delete(destroy.url(removing.uuid), {
                  onFinish: () => setRemoving(null),
                })
              }
            >
              Remove
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </XPage>
  );
}
