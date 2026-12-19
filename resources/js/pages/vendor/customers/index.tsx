import { XPage } from "@/components/x/page/x-page";
import { XDataTable } from "@/components/x/table/x-data-table";
import type { XDataTableColumn } from "@/components/x/table/x-data-table-type";
import { index, show } from "@/generated/routes/vendor/customers";
import { Entity } from "@/lib/permissions";

type Customer = {
  uuid: string;
  name: string;
  phone: string;
  email: string | null;
  open_tickets_count: number;
  tickets_count: number;
};

const columns: XDataTableColumn<Customer>[] = [
  { enableColumnFilter: true, enableSorting: true, header: "Name", id: "name" },
  {
    enableColumnFilter: true,
    enableSorting: false,
    header: "Phone",
    id: "phone",
  },
  {
    cell: ({ row }) => row.original.email ?? "—",
    enableSorting: false,
    header: "Email",
    id: "email",
  },
  { enableSorting: false, header: "Open", id: "open_tickets_count" },
  { enableSorting: false, header: "Tickets", id: "tickets_count" },
];

export default function Customers() {
  return (
    <XPage breadcrumbs={[{ label: "Customers" }]}>
      <XDataTable<Customer>
        actionRoutes={{ view: (row) => show(row.uuid).url }}
        actions={[{ action: "view" }]}
        columns={columns}
        entity={Entity.Tickets}
        propKey="customers"
        routeUrl={index.url()}
        title="Customers"
      />
    </XPage>
  );
}
