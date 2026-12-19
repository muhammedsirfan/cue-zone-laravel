import { Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { XPage } from "@/components/x/page/x-page";
import { index, update } from "@/generated/routes/vendor/customers";
import { create, show as showTicket } from "@/generated/routes/vendor/tickets";
import { formatDate } from "@/lib/datetime";
import { TicketStatusBadge } from "../tickets/_components/ticket-status-badge";

type Option = { label: string; value: string };

type Customer = {
  uuid: string;
  name: string;
  phone: string;
  email: string | null;
  preferred_language: string;
  recording_consent: boolean;
  recording_consent_at: string | null;
  notes: string | null;
};

type TicketRow = {
  uuid: string;
  number: string;
  status: string;
  status_label: string;
  item: string;
  problem: string;
  final_amount: string | null;
  assignee: string | null;
  created_at: string;
  closed_at: string | null;
};

type Props = {
  customer: Customer;
  tickets: TicketRow[];
  languages: Option[];
  canCreate: boolean;
};

type CustomerValues = {
  name: string;
  phone: string;
  email: string;
  preferred_language: string;
  recording_consent: boolean;
  notes: string;
};

export default function ShowCustomer({
  customer,
  tickets,
  languages,
  canCreate,
}: Props) {
  return (
    <XPage
      actions={
        canCreate && (
          <Button
            render={
              <Link
                href={create.url({ query: { customer: customer.uuid } })}
              />
            }
          >
            New ticket
          </Button>
        )
      }
      breadcrumbs={[
        { href: index.url(), label: "Customers" },
        { label: customer.name },
      ]}
      description={[customer.phone, customer.email].filter(Boolean).join(" · ")}
    >
      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>Tickets</CardTitle>
          </CardHeader>
          <CardContent className="flex flex-col divide-y text-sm">
            {tickets.length === 0 && (
              <p className="text-muted-foreground">No tickets yet.</p>
            )}
            {tickets.map((ticket) => (
              <Link
                className="hover:bg-muted flex flex-wrap items-center justify-between gap-2 py-3"
                href={showTicket.url(ticket.uuid)}
                key={ticket.uuid}
              >
                <div>
                  <p className="font-medium">
                    {ticket.number} · {ticket.item}
                  </p>
                  <p className="text-muted-foreground line-clamp-1">
                    {ticket.problem}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <span className="text-muted-foreground text-xs">
                    {formatDate(ticket.created_at)}
                  </span>
                  <TicketStatusBadge
                    label={ticket.status_label}
                    status={ticket.status}
                  />
                </div>
              </Link>
            ))}
          </CardContent>
        </Card>

        <XForm<CustomerValues>
          action={update.url(customer.uuid)}
          defaultValues={{
            email: customer.email ?? "",
            name: customer.name,
            notes: customer.notes ?? "",
            phone: customer.phone,
            preferred_language: customer.preferred_language,
            recording_consent: customer.recording_consent,
          }}
          method="put"
          submitLabel="Save"
          syncDefaults
          title="Details"
        >
          <XFormInput
            label="Name"
            name="name"
            required
            wrapperClassName="col-span-full"
          />
          <XFormInput
            label="Phone"
            name="phone"
            required
            type="tel"
            wrapperClassName="col-span-full"
          />
          <XFormInput
            label="Email"
            name="email"
            type="email"
            wrapperClassName="col-span-full"
          />
          <XFormDropdown
            label="Preferred language"
            name="preferred_language"
            options={languages}
            wrapperClassName="col-span-full"
          />
          <XFormSwitch
            description={
              customer.recording_consent_at
                ? `Agreed ${formatDate(customer.recording_consent_at)}`
                : undefined
            }
            label="Agrees to calls being recorded"
            name="recording_consent"
          />
          <XFormTextArea
            label="Notes"
            name="notes"
            wrapperClassName="col-span-full"
          />
        </XForm>
      </div>
    </XPage>
  );
}
