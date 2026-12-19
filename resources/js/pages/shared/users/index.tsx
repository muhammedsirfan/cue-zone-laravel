import { router } from "@inertiajs/react";
import { LogIn, Mail } from "lucide-react";
import { useRef, useState } from "react";
import { CredentialsDialog } from "@/components/x/auth/credentials-dialog";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormPassword } from "@/components/x/form/components/x-form-password";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import type { XBreadcrumbItem } from "@/components/x/page/x-breadcrumbs";
import { XPage } from "@/components/x/page/x-page";
import { SwitchCell } from "@/components/x/table/cells/switch-cell";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { login } from "@/generated/routes";
import { start as startImpersonation } from "@/generated/routes/impersonate";
import { useAppTool } from "@/hooks/use-app-tool";
import { usePanelRoutes } from "@/hooks/use-panel-routes";
import { Action, Entity } from "@/lib/permissions";

type User = {
  id: number;
  uuid: string;
  name: string;
  email: string;
  role?: string | null;
  status: number;
  /** Whether the current user is allowed to impersonate this row (server-computed). */
  can_impersonate?: boolean;
};

const buildColumns = (
  cellUrl: (uuid: string) => string
): XDataTableColumn<User>[] => [
  {
    enableColumnFilter: true,
    enableSorting: true,
    header: "Name",
    id: "name",
  },
  {
    enableColumnFilter: true,
    enableSorting: true,
    header: "Email",
    id: "email",
  },
  {
    cell: ({ row }) =>
      row.original.role ? (
        <span className="capitalize">{row.original.role}</span>
      ) : (
        <span className="text-muted-foreground">—</span>
      ),
    enableColumnFilter: false,
    enableSorting: false,
    header: "Role",
    id: "role",
  },
  {
    cell: ({ row }) => (
      <SwitchCell
        field="status"
        url={cellUrl(row.original.uuid)}
        value={row.original.status === 1}
      />
    ),
    enableColumnFilter: true,
    enableSorting: false,
    header: "Status",
    id: "status",
    meta: {
      label: "Status",
      options: [
        { label: "Active", value: "1" },
        { label: "Inactive", value: "0" },
      ],
      variant: "multiSelect" as const,
    },
  },
];

const breadcrumbs: XBreadcrumbItem[] = [{ label: "Users" }];

type UserDialogValues = {
  uuid?: string;
  name: string;
  email: string;
  role: string;
  password: string;
};

type Credentials = { email: string; password: string };

const initialValues: UserDialogValues = {
  email: "",
  name: "",
  password: "",
  role: "",
};

type UsersPage = {
  rows: User[];
  meta: { currentPage: number; lastPage: number; total: number };
};

type SearchArgs = {
  search?: string;
  status?: "active" | "inactive";
  page?: number;
};

const searchSchema = {
  properties: {
    page: { minimum: 1, type: "integer" },
    search: { description: "Matches name or email.", type: "string" },
    status: { enum: ["active", "inactive"], type: "string" },
  },
  type: "object",
};

type CreateFormArgs = { name: string; email: string; role?: string };

const createFormSchema = {
  properties: {
    email: { format: "email", type: "string" },
    name: { type: "string" },
    role: {
      description: "Role name, as shown in the Role column.",
      type: "string",
    },
  },
  required: ["name", "email"],
  type: "object",
};

function useUserTools(
  indexUrl: string,
  openSheet: (values: UserDialogValues) => void
) {
  useAppTool<SearchArgs>({
    annotations: { readOnlyHint: true, untrustedContentHint: true },
    description:
      "Search the users list on this page. The visible table shows the same results.",
    execute: ({ search, status, page }) => {
      const params: Record<string, string> = {};
      if (search) {
        params["filter[search]"] = search;
      }
      if (status) {
        params["filter[status]"] = status === "active" ? "1" : "0";
      }
      if (page && page > 1) {
        params.page = String(page);
      }

      return new Promise((resolve, reject) => {
        router.get(indexUrl, params, {
          onFinish: () => reject(new Error("Could not load users.")),
          only: ["users"],
          onSuccess: (response) => {
            const { rows, meta } = response.props.users as UsersPage;
            resolve({
              lastPage: meta.lastPage,
              page: meta.currentPage,
              total: meta.total,
              users: rows.map(
                ({ uuid, name, email, role, status: active }) => ({
                  email,
                  name,
                  role: role ?? null,
                  status: active === 1 ? "active" : "inactive",
                  uuid,
                })
              ),
            });
          },
          preserveScroll: true,
          preserveState: true,
          replace: true,
        });
      });
    },
    inputSchema: searchSchema,
    name: "users_search",
    permission: { action: Action.Read, entity: Entity.Users },
  });

  useAppTool<CreateFormArgs>({
    annotations: { consequentialHint: true },
    description:
      "Open the Create User form prefilled. It does not save: the user sets a password and submits.",
    execute: ({ name, email, role }) => {
      openSheet({ ...initialValues, email, name, role: role ?? "" });

      return "The Create User form is open for the user to review and submit.";
    },
    inputSchema: createFormSchema,
    name: "users_open_create_form",
    permission: { action: Action.Create, entity: Entity.Users },
  });
}

export default function Users() {
  const { openSheet, sheet } = useXFormSheet<UserDialogValues>();
  const { roles, users: userRoutes } = usePanelRoutes();
  useUserTools(userRoutes.index.url(), openSheet);
  const columns = buildColumns((uuid) => userRoutes.cell(uuid).url);

  // One mounted sheet serves both create and edit: an editing `uuid` switches
  // the target route + method, and `XFormSheet` keeps both reactive.
  const editingUuid = sheet.values?.uuid;
  const isEditing = Boolean(editingUuid);
  const [credentials, setCredentials] = useState<Credentials | null>(null);
  const submitted = useRef<UserDialogValues | null>(null);

  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XFormSheet
        action={
          editingUuid
            ? userRoutes.update(editingUuid).url
            : userRoutes.store.url()
        }
        method={editingUuid ? "put" : "post"}
        onSuccess={() => {
          if (editingUuid) {
            return;
          }

          const data = submitted.current;
          submitted.current = null;

          if (data?.email && data.password) {
            setCredentials({ email: data.email, password: data.password });
          }
        }}
        sheet={sheet}
        title={isEditing ? "Edit User" : "Create User"}
        // `onSuccess` receives no payload, so capture what was last submitted.
        transform={(data) => {
          submitted.current = data;

          return data;
        }}
      >
        <XFormInput
          autoComplete="off"
          label="Name"
          name="name"
          placeholder="Jane Cooper"
          required
        />
        <XFormDropdown
          label="Role"
          name="role"
          placeholder="Select a role…"
          required
          transform={(rows: { id: number; name: string }[]) =>
            rows.map((role) => ({ label: role.name, value: role.name }))
          }
          url={roles.search.url()}
        />
        <XFormInput
          autoComplete="off"
          label="Email"
          name="email"
          placeholder="jane@example.com"
          prefix={<Mail />}
          required
          spellCheck={false}
          type="email"
        />
        <XFormPassword
          autoComplete="new-password"
          generate={!isEditing}
          label="Password"
          name="password"
          placeholder={isEditing ? "Leave blank to keep current" : undefined}
          required={!isEditing}
        />
      </XFormSheet>

      {credentials ? (
        <CredentialsDialog
          email={credentials.email}
          loginUrl={new URL(login().url, window.location.origin).href}
          onOpenChange={(open) => {
            if (!open) {
              setCredentials(null);
            }
          }}
          open
          password={credentials.password}
        />
      ) : null}

      <XDataTable<User>
        actionRoutes={{ destroy: (row) => userRoutes.destroy(row.uuid).url }}
        actions={[
          {
            action: "custom",
            icon: <LogIn className="h-4 w-4" />,
            name: "Login as",
            onClick: (row) => {
              router.post(startImpersonation(row.uuid).url);
            },
            show: (row) => row.can_impersonate === true,
          },
          {
            action: "edit",
            onClick: (row) => {
              openSheet({
                email: row.email,
                name: row.name,
                password: "",
                role: row.role ?? "",
                uuid: row.uuid,
              });
            },
          },
          { action: "delete" },
        ]}
        columns={columns}
        entity={Entity.Users}
        exportUrl={userRoutes.export.url()}
        propKey="users"
        queuedExportKey="users"
        routeUrl={userRoutes.index.url()}
        title="Users"
        titleButtons={[
          {
            label: "Create User",
            onClick: () => {
              openSheet(initialValues);
            },
            type: "create",
          },
        ]}
      />
    </XPage>
  );
}
