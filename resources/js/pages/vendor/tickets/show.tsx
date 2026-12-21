import { Link, router } from "@inertiajs/react";
import type { ReactNode } from "react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XFormCheckBox } from "@/components/x/form/components/x-form-checkbox";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { XForm } from "@/components/x/form/x-form";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import { done as callbackDone } from "@/generated/routes/vendor/callbacks";
import { show as showCustomer } from "@/generated/routes/vendor/customers";
import {
  assign,
  hold,
  index,
  label as printLabel,
  note,
  receipt,
  release,
  transition,
} from "@/generated/routes/vendor/tickets";
import { formatDate, formatDateTime } from "@/lib/datetime";
import { RecordForm, type RecordType } from "./_components/record-forms";
import { type Item, TicketItems } from "./_components/ticket-items";
import { type Photo, TicketPhotos } from "./_components/ticket-photos";
import { TicketStatusBadge } from "./_components/ticket-status-badge";

type Option = { label: string; value: string };
type Answer = { label: string; value: string };

type Ticket = {
  uuid: string;
  number: string;
  status: string;
  status_label: string;
  version: number;
  is_open: boolean;
  priority: string;
  overdue: boolean;
  on_hold: boolean;
  hold_reason: string | null;
  hold_note: string | null;
  hold_since: string | null;
  resolution: string | null;
  problem: string;
  service_type: string;
  item_identifier_label: string;
  estimated_cost: string | null;
  final_amount: string | null;
  expected_delivery_on: string | null;
  created_at: string;
  created_by: string | null;
  assignee: string | null;
  assigned_to: string | null;
  custom_fields: Answer[];
  customer: { uuid: string; name: string; phone: string; email: string | null };
  items: Item[];
  tracking_url: string | null;
  resend_url: string | null;
  links_url: string | null;
  label_enabled: boolean;
  currency: string | null;
};

type Event = {
  correction_url: string | null;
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

type Stamp = { id: number; by: string | null; at: string };

type Records = {
  inspections: (Stamp & { findings: string })[];
  estimate:
    | (Stamp & {
        subtotal: string;
        tax_percent: string;
        tax_amount: string;
        total: string;
        notes: string | null;
        lines: {
          id: number;
          kind: string;
          description: string;
          quantity: string;
          unit_price: string;
          line_total: string;
        }[];
      })
    | null;
  approval:
    | (Stamp & {
        decision: string;
        decided_by_name: string;
        reason: string | null;
      })
    | null;
  repairs: (Stamp & { notes: string })[];
  tests: (Stamp & { outcome: string; notes: string | null })[];
  handover:
    | (Stamp & { collected_by_name: string; amount_collected: string | null })
    | null;
};

type Move = {
  to: string;
  label: string;
  needs_reason: boolean;
  blocked_by: string[];
};

type Props = {
  ticket: Ticket;
  timeline: Event[];
  callbacks: Callback[];
  chatUrl: string | null;
  promptLabels: boolean;
  invoiceUrl: string;
  records: Records;
  photos: Photo[];
  photoKinds: Option[];
  moves: Move[];
  forms: RecordType[];
  holdReasons: Option[];
  can: {
    assign: boolean;
    note: boolean;
    hold: boolean;
    release: boolean;
    removePhotos: boolean;
    editItems: boolean;
    removeItems: boolean;
  };
  staff: Option[];
};

type ReasonValues = { status: string; note: string; version: number };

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

  if (event.type === "customer_decision") {
    return event.data?.decision === "approved"
      ? "Customer approved the estimate"
      : "Customer declined the estimate";
  }

  const labels: Record<string, string> = {
    approval: "Customer decision recorded",
    assigned: "Assignment changed",
    callback_done: "Call back done",
    callback_requested: "Customer asked for a call back",
    estimate: "Estimate made",
    handover: "Item handed back",
    hold: "Put on hold",
    inspection: "Inspection recorded",
    photo_removed: "Photo removed",
    photos: "Photos added",
    release: "Hold released",
    repair: "Repair recorded",
    test: "Test recorded",
  };

  return labels[event.type] ?? "Note";
}

function Entry({
  title,
  stamp,
  children,
}: {
  title: string;
  stamp: Stamp;
  children: ReactNode;
}) {
  return (
    <div className="flex flex-col gap-1">
      <p className="font-medium">{title}</p>
      {children}
      <p className="text-muted-foreground text-xs">
        {formatDateTime(stamp.at)}
        {stamp.by ? ` · ${stamp.by}` : ""}
      </p>
    </div>
  );
}

function WorkDone({
  records,
  currency,
}: {
  records: Records;
  currency: string | null;
}) {
  const { estimate, approval, handover } = records;

  return (
    <CardContent className="flex flex-col gap-4 text-sm">
      {records.inspections.map((entry) => (
        <Entry key={`i${entry.id}`} stamp={entry} title="Inspection">
          <p className="whitespace-pre-line">{entry.findings}</p>
        </Entry>
      ))}
      {estimate && (
        <Entry stamp={estimate} title="Estimate">
          <ul className="flex flex-col gap-1">
            {estimate.lines.map((line) => (
              <li className="flex justify-between gap-4" key={line.id}>
                <span>
                  {line.description} × {line.quantity}
                </span>
                <span>{money(line.line_total, currency)}</span>
              </li>
            ))}
            <li className="flex justify-between gap-4">
              <span>Tax ({estimate.tax_percent}%)</span>
              <span>{money(estimate.tax_amount, currency)}</span>
            </li>
            <li className="flex justify-between gap-4 font-medium">
              <span>Total</span>
              <span>{money(estimate.total, currency)}</span>
            </li>
          </ul>
          {estimate.notes && (
            <p className="whitespace-pre-line">{estimate.notes}</p>
          )}
        </Entry>
      )}
      {approval && (
        <Entry stamp={approval} title="Decision">
          <p>
            {approval.decision === "approved" ? "Approved" : "Declined"} by{" "}
            {approval.decided_by_name}
            {approval.reason ? `: ${approval.reason}` : ""}
          </p>
        </Entry>
      )}
      {records.repairs.map((entry) => (
        <Entry key={`r${entry.id}`} stamp={entry} title="Repair">
          <p className="whitespace-pre-line">{entry.notes}</p>
        </Entry>
      ))}
      {records.tests.map((entry) => (
        <Entry
          key={`t${entry.id}`}
          stamp={entry}
          title={entry.outcome === "passed" ? "Test passed" : "Test failed"}
        >
          {entry.notes && <p className="whitespace-pre-line">{entry.notes}</p>}
        </Entry>
      ))}
      {handover && (
        <Entry stamp={handover} title="Handover">
          <p>
            Collected by {handover.collected_by_name}
            {handover.amount_collected
              ? `, paid ${money(handover.amount_collected, currency)}`
              : ""}
          </p>
        </Entry>
      )}
    </CardContent>
  );
}

export default function ShowTicket({
  chatUrl,
  promptLabels,
  invoiceUrl,
  ticket,
  timeline,
  callbacks,
  records,
  photos,
  photoKinds,
  moves,
  forms,
  holdReasons,
  can,
  staff,
}: Props) {
  const { openSheet, sheet } = useXFormSheet<ReasonValues>();
  const hasRecords =
    records.inspections.length > 0 || records.estimate !== null;

  const make = (move: Move) => {
    const values = { note: "", status: move.to, version: ticket.version };

    if (move.needs_reason) {
      openSheet(values);

      return;
    }

    router.post(transition.url(ticket.uuid), values, { preserveScroll: true });
  };

  return (
    <XPage
      badges={
        <>
          <TicketStatusBadge
            label={ticket.status_label}
            status={ticket.status}
          />
          {ticket.overdue && <Badge variant="destructive">Overdue</Badge>}
          {ticket.on_hold && (
            <Badge variant="destructive">On hold: {ticket.hold_reason}</Badge>
          )}
        </>
      }
      breadcrumbs={[
        { href: index.url(), label: "Tickets" },
        { label: ticket.number },
      ]}
      description={`${ticket.service_type} · received ${formatDateTime(ticket.created_at)}${ticket.created_by ? ` by ${ticket.created_by}` : ""}`}
    >
      {promptLabels && ticket.label_enabled && (
        <div className="mb-3 flex items-center justify-between gap-4 rounded-lg border p-4">
          <span>Ticket created. Attach a label to each item.</span>
          <Button render={<a href={printLabel.url(ticket.uuid)} target="_blank" rel="noopener" />}>Print labels</Button>
        </div>
      )}
      <XFormSheet
        action={transition.url(ticket.uuid)}
        method="post"
        sheet={sheet}
        title="Give a reason"
      >
        <XFormTextArea
          label="Reason"
          name="note"
          required
          wrapperClassName="col-span-full"
        />
      </XFormSheet>

      <div className="grid gap-4 lg:grid-cols-3">
        <div className="flex flex-col gap-4 lg:col-span-2">
          {moves.length > 0 && (
            <Card>
              <CardHeader>
                <CardTitle>Next step</CardTitle>
              </CardHeader>
              <CardContent className="flex flex-col gap-2">
                {moves.map((move) => (
                  <div
                    className="flex flex-wrap items-center gap-2"
                    key={move.to}
                  >
                    <Button
                      disabled={move.blocked_by.length > 0}
                      onClick={() => make(move)}
                      size="sm"
                      variant={move.needs_reason ? "outline" : "default"}
                    >
                      {move.label}
                    </Button>
                    <span className="text-muted-foreground text-sm">
                      {move.blocked_by.join(" ")}
                    </span>
                  </div>
                ))}
              </CardContent>
            </Card>
          )}

          {forms.map((type) => (
            <RecordForm key={type} ticket={ticket.uuid} type={type} />
          ))}

          {ticket.on_hold && (
            <Card>
              <CardHeader>
                <CardTitle>On hold</CardTitle>
              </CardHeader>
              <CardContent className="flex flex-col gap-2 text-sm">
                <p>
                  {ticket.hold_reason}
                  {ticket.hold_note ? `: ${ticket.hold_note}` : ""}
                </p>
                {can.release && (
                  <Button
                    className="self-start"
                    onClick={() =>
                      router.delete(release.url(ticket.uuid), {
                        preserveScroll: true,
                      })
                    }
                    size="sm"
                  >
                    Release hold
                  </Button>
                )}
              </CardContent>
            </Card>
          )}

          {can.hold && (
            <XForm<{ reason: string; note: string; version: number }>
              action={hold.url(ticket.uuid)}
              defaultValues={{
                note: "",
                reason: "waiting_parts",
                version: ticket.version,
              }}
              inPageHeader={false}
              method="post"
              submitLabel="Put on hold"
              syncDefaults
              title="Put on hold"
            >
              <XFormDropdown
                label="Waiting for"
                name="reason"
                options={holdReasons}
                required
              />
              <XFormInput label="Note" name="note" />
            </XForm>
          )}

          <TicketPhotos
            canAdd={can.note && ticket.is_open}
            canRemove={can.removePhotos}
            kinds={photoKinds}
            photos={photos}
            ticket={ticket.uuid}
          />

          {hasRecords && (
            <Card>
              <CardHeader>
                <CardTitle>Work done</CardTitle>
              </CardHeader>
              <WorkDone currency={ticket.currency} records={records} />
            </Card>
          )}

          <TicketItems
            canEdit={can.editItems}
            canRemove={can.removeItems}
            identifierLabel={ticket.item_identifier_label}
            items={ticket.items}
            ticketUuid={ticket.uuid}
            version={ticket.version}
          />

          <Card>
            <CardHeader>
              <CardTitle>Job</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
              <p className="whitespace-pre-line">{ticket.problem}</p>
              <Facts
                rows={[
                  ...ticket.custom_fields,
                  {
                    label: "Estimated cost",
                    value: money(ticket.estimated_cost, ticket.currency),
                  },
                  { label: "Outcome", value: ticket.resolution ?? "" },
                  { label: "Priority", value: ticket.priority },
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
                      {event.correction_url && (
                        <button className="me-3 underline" type="button" onClick={() => {
                          const note = window.prompt("Append a correction. The original remains visible.", event.note ?? "");
                          if (note?.trim() && event.correction_url) {
                            router.post(event.correction_url, {note}, {preserveScroll: true});
                          }
                        }}>Correct note</button>
                      )}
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
                      description="It appears on the customer's tracking page. Leave it off for internal notes."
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
              <CardTitle>Print and share</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-3 text-sm">
              <div className="flex flex-wrap gap-2">
                <Button
                  render={
                    <a
                      href={receipt.url(ticket.uuid)}
                      rel="noopener"
                      target="_blank"
                    />
                  }
                  size="sm"
                  variant="outline"
                >
                  Receipt
                </Button>
                {chatUrl && (
                  <Button render={<a href={chatUrl} />} size="sm" variant="outline">
                    Messages
                  </Button>
                )}
                <Button render={<a href={invoiceUrl} />} size="sm" variant="outline">
                  Invoices
                </Button>
                {(["estimate", "handover"] as const).map(document => records[document] && (
                  <Button key={document} render={<a href={receipt.url(ticket.uuid,{query:{document}})} rel="noopener" target="_blank"/>} size="sm" variant="outline">
                    {document === "estimate" ? "Estimate" : "Handover note"}
                  </Button>
                ))}
                {ticket.label_enabled && (
                <Button
                  render={
                    <a
                      href={printLabel.url(ticket.uuid)}
                      rel="noopener"
                      target="_blank"
                    />
                  }
                  size="sm"
                  variant="outline"
                >
                  Label
                </Button>
                )}
              </div>
              <div>
                <p className="text-muted-foreground">Customer tracking link</p>
                {ticket.tracking_url ? <a
                  className="break-all underline"
                  href={ticket.tracking_url}
                  rel="noopener"
                  target="_blank"
                >
                  {ticket.tracking_url}
                </a> : <p>Tracking disabled</p>}
                {ticket.tracking_url && ticket.resend_url && (
                  <Button size="sm" variant="outline" onClick={() => {
                    if (ticket.resend_url && window.confirm("Send the tracking link to the customer's saved email?")) {
                      router.post(ticket.resend_url, {}, {preserveScroll: true});
                    }
                  }}>Email tracking link</Button>
                )}
                {ticket.links_url && (
                  <details className="mt-3">
                    <summary>Manage QR links</summary>
                    <p className="py-2">Replacing or disabling a link invalidates every printed copy of that code.</p>
                    {(["tracking", "scan"] as const).map(kind => (
                      <div className="mt-2 flex flex-wrap items-center gap-2" key={kind}>
                        <span>{kind === "scan" ? "Staff label" : "Customer link"}</span>
                        {["rotate", "disable"].map(action => (
                          <Button key={action} size="sm" variant="outline" onClick={() => {
                            if (ticket.links_url && window.confirm("Invalidate the old " + kind + " code?")) {
                              router.post(ticket.links_url, {kind, action}, {preserveScroll: true});
                            }
                          }}>{action === "rotate" ? "Replace" : "Disable"}</Button>
                        ))}
                      </div>
                    ))}
                  </details>
                )}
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
