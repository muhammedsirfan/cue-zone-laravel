import { Link, router } from "@inertiajs/react";
import { QrImage } from "@/components/project/qr-image";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XFormCheckBox } from "@/components/x/form/components/x-form-checkbox";
import { XFormConditional } from "@/components/x/form/components/x-form-conditional";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { done as callbackDone } from "@/generated/routes/vendor/callbacks";
import { show as showCustomer } from "@/generated/routes/vendor/customers";
import { show as showDevice, sticker } from "@/generated/routes/vendor/devices";
import {
  assign,
  index,
  jobCard,
  note,
  transition,
} from "@/generated/routes/vendor/tickets";
import { formatDate, formatDateTime } from "@/lib/datetime";
import { TicketStatusBadge } from "./_components/ticket-status-badge";

type Option = { label: string; value: string };
type Answer = { label: string; value: string };

type Ticket = {
  uuid: string;
  number: string;
  status: string;
  status_label: string;
  held_from: string | null;
  problem: string;
  template: string;
  diagnosis: string | null;
  estimated_cost: string | null;
  decision: string | null;
  final_amount: string | null;
  expected_delivery_on: string | null;
  created_at: string;
  created_by: string | null;
  assignee: string | null;
  assigned_to: string | null;
  visit_details: Answer[];
  customer: { uuid: string; name: string; phone: string; email: string | null };
  device: {
    uuid: string;
    code: string;
    label: string;
    details: Answer[];
    qr: { url: string; svg: string };
  };
  currency: string | null;
};

type Event = {
  id: number;
  type: string;
  from: string | null;
  to: string | null;
  note: string | null;
  is_public: boolean;
  data: Record<string, string> | null;
  user: string | null;
  at: string;
};

type Callback = {
  uuid: string;
  note: string | null;
  open: boolean;
  handled_by: string | null;
  handled_at: string | null;
  at: string;
};

type Props = {
  ticket: Ticket;
  timeline: Event[];
  callbacks: Callback[];
  nextStatuses: (Option & { needs_reason: boolean })[];
  can: { assign: boolean; note: boolean };
  staff: Option[];
};

type MoveValues = {
  status: string;
  note: string;
  diagnosis: string;
  estimated_cost: string;
  final_amount: string;
  expected_delivery_on: string;
};

function Facts({ rows }: { rows: Answer[] }) {
  return (
    <dl className="grid gap-x-4 gap-y-2 text-sm md:grid-cols-2">
      {rows.map((row) => (
        <div key={row.label}>
          <dt className="text-muted-foreground">{row.label}</dt>
          <dd>{row.value || "—"}</dd>
        </div>
      ))}
    </dl>
  );
}

function money(amount: string | null, currency: string | null): string {
  return amount === null ? "—" : `${currency ?? ""} ${amount}`.trim();
}

function describe(event: Event): string {
  if (event.type === "created") {
    return "Ticket raised";
  }

  if (event.from && event.to) {
    return `${event.from} → ${event.to}`;
  }

  const labels: Record<string, string> = {
    assigned: "Assignment changed",
    callback_done: "Call back done",
    callback_requested: "Customer asked for a call back",
    customer_decision:
      event.data?.decision === "approved"
        ? "Customer approved the estimate"
        : "Customer declined the estimate",
  };

  return labels[event.type] ?? "Note";
}

const decisionLabels: Record<string, string> = {
  approved: "Approved",
  rejected: "Declined",
};

export default function ShowTicket({
  ticket,
  timeline,
  callbacks,
  nextStatuses,
  can,
  staff,
}: Props) {
  const { openSheet, sheet } = useXFormSheet<MoveValues>();
  const needsReason = new Set(
    nextStatuses
      .filter((status) => status.needs_reason)
      .map((status) => status.value)
  );

  return (
    <XPage
      actions={
        nextStatuses.length > 0 && (
          <Button
            onClick={() =>
              openSheet({
                diagnosis: ticket.diagnosis ?? "",
                estimated_cost: ticket.estimated_cost ?? "",
                expected_delivery_on: ticket.expected_delivery_on ?? "",
                final_amount: ticket.final_amount ?? "",
                note: "",
                status: ticket.status,
              })
            }
          >
            Update status
          </Button>
        )
      }
      badges={
        <TicketStatusBadge label={ticket.status_label} status={ticket.status} />
      }
      breadcrumbs={[
        { href: index.url(), label: "Tickets" },
        { label: ticket.number },
      ]}
      description={`${ticket.template} · received ${formatDateTime(ticket.created_at)}${ticket.created_by ? ` by ${ticket.created_by}` : ""}`}
    >
      <XFormSheet
        action={transition.url(ticket.uuid)}
        method="post"
        sheet={sheet}
        title="Update status"
      >
        <XFormDropdown
          label="Move to"
          name="status"
          options={nextStatuses}
          required
        />
        <XFormConditional
          when={(data) => (data as MoveValues).status === "diagnosed"}
        >
          <XFormTextArea
            label="Diagnosis"
            name="diagnosis"
            required
            wrapperClassName="col-span-full"
          />
          <XFormInput
            label="Estimated cost"
            min={0}
            name="estimated_cost"
            required
            type="number"
          />
        </XFormConditional>
        <XFormConditional
          when={(data) => (data as MoveValues).status === "ready"}
        >
          <XFormInput
            label="Final amount"
            min={0}
            name="final_amount"
            required
            type="number"
          />
        </XFormConditional>
        <XFormDatePicker
          label="Promised delivery"
          name="expected_delivery_on"
        />
        <XFormConditional
          when={(data) => needsReason.has((data as MoveValues).status)}
        >
          <XFormTextArea
            label="Reason"
            name="note"
            required
            wrapperClassName="col-span-full"
          />
        </XFormConditional>
      </XFormSheet>

      <div className="grid gap-4 lg:grid-cols-3">
        <div className="flex flex-col gap-4 lg:col-span-2">
          <Card>
            <CardHeader>
              <CardTitle>Job</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
              <p className="whitespace-pre-line">{ticket.problem}</p>
              <Facts
                rows={[
                  ...ticket.visit_details,
                  { label: "Diagnosis", value: ticket.diagnosis ?? "" },
                  {
                    label: "Estimated cost",
                    value: money(ticket.estimated_cost, ticket.currency),
                  },
                  {
                    label: "Customer decision",
                    value: ticket.decision
                      ? (decisionLabels[ticket.decision] ?? ticket.decision)
                      : "",
                  },
                  {
                    label: "Final amount",
                    value: money(ticket.final_amount, ticket.currency),
                  },
                  {
                    label: "Promised delivery",
                    value: ticket.expected_delivery_on
                      ? formatDate(ticket.expected_delivery_on)
                      : "",
                  },
                  ...(ticket.held_from
                    ? [{ label: "Held from", value: ticket.held_from }]
                    : []),
                ]}
              />
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>Timeline</CardTitle>
            </CardHeader>
            <CardContent>
              <ol className="flex flex-col gap-3 border-s ps-4">
                {timeline.map((event) => (
                  <li key={event.id}>
                    <p className="flex items-center gap-2 text-sm font-medium">
                      {describe(event)}
                      {event.is_public && (
                        <Badge variant="secondary">Shown to customer</Badge>
                      )}
                    </p>
                    {event.note && (
                      <p className="text-sm whitespace-pre-line">
                        {event.note}
                      </p>
                    )}
                    <p className="text-muted-foreground text-xs">
                      {formatDateTime(event.at)}
                      {event.user ? ` · ${event.user}` : ""}
                    </p>
                  </li>
                ))}
              </ol>
              {can.note && (
                <div className="mt-4">
                  <XForm<{ note: string; is_public: boolean }>
                    action={note.url(ticket.uuid)}
                    card={false}
                    defaultValues={{ is_public: false, note: "" }}
                    method="post"
                    submitLabel="Add note"
                  >
                    <XFormTextArea
                      label="Note"
                      name="note"
                      required
                      wrapperClassName="col-span-full"
                    />
                    <XFormCheckBox
                      description="It appears on the customer's QR status page. Leave it off for internal notes."
                      label="Show to customer"
                      name="is_public"
                    />
                  </XForm>
                </div>
              )}
            </CardContent>
          </Card>
        </div>

        <div className="flex flex-col gap-4">
          {callbacks.length > 0 && (
            <Card>
              <CardHeader>
                <CardTitle>Call-back requests</CardTitle>
              </CardHeader>
              <CardContent className="flex flex-col gap-3 text-sm">
                {callbacks.map((callback) => (
                  <div className="flex flex-col gap-1" key={callback.uuid}>
                    <p className="font-medium">
                      {callback.open ? "Waiting for a call" : "Called back"}
                    </p>
                    {callback.note && (
                      <p className="whitespace-pre-line">{callback.note}</p>
                    )}
                    <p className="text-muted-foreground text-xs">
                      Asked {formatDateTime(callback.at)}
                      {callback.handled_at
                        ? ` · done ${formatDateTime(callback.handled_at)}${callback.handled_by ? ` by ${callback.handled_by}` : ""}`
                        : ""}
                    </p>
                    {callback.open && can.note && (
                      <Button
                        className="self-start"
                        onClick={() =>
                          router.post(callbackDone.url(callback.uuid), {}, {
                            preserveScroll: true,
                          })
                        }
                        size="sm"
                        variant="outline"
                      >
                        Mark called back
                      </Button>
                    )}
                  </div>
                ))}
              </CardContent>
            </Card>
          )}
          <Card>
            <CardHeader>
              <CardTitle>Customer</CardTitle>
            </CardHeader>
            <CardContent className="text-sm">
              <Link
                className="font-medium underline"
                href={showCustomer.url(ticket.customer.uuid)}
              >
                {ticket.customer.name}
              </Link>
              <p>{ticket.customer.phone}</p>
              <p className="text-muted-foreground">{ticket.customer.email}</p>
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle>Device</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-3 text-sm">
              <Link
                className="font-medium underline"
                href={showDevice.url(ticket.device.uuid)}
              >
                {ticket.device.code} · {ticket.device.label}
              </Link>
              <Facts rows={ticket.device.details} />
              <QrImage
                className="size-32 self-center"
                label={ticket.device.code}
                svg={ticket.device.qr.svg}
              />
              <div className="flex flex-wrap gap-2">
                <Button
                  render={
                    <a
                      href={sticker.url(ticket.device.uuid)}
                      rel="noopener"
                      target="_blank"
                    />
                  }
                  size="sm"
                  variant="outline"
                >
                  Print sticker
                </Button>
                <Button
                  render={
                    <a
                      href={jobCard.url(ticket.uuid)}
                      rel="noopener"
                      target="_blank"
                    />
                  }
                  size="sm"
                  variant="outline"
                >
                  Job card
                </Button>
              </div>
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle>Assigned to</CardTitle>
            </CardHeader>
            <CardContent>
              {can.assign ? (
                <XForm<{ assigned_to: string }>
                  action={assign.url(ticket.uuid)}
                  card={false}
                  defaultValues={{ assigned_to: ticket.assigned_to ?? "" }}
                  method="post"
                  submitLabel="Save"
                  syncDefaults
                  transform={(data) => ({
                    assigned_to: data.assigned_to || null,
                  })}
                >
                  <XFormDropdown
                    clearable
                    label="Staff member"
                    name="assigned_to"
                    options={staff}
                    wrapperClassName="col-span-full"
                  />
                </XForm>
              ) : (
                <p className="text-sm">{ticket.assignee ?? "Unassigned"}</p>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </XPage>
  );
}
