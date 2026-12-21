import { Form, Head, Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Textarea } from "@/components/shadcn/ui/textarea";
import { callback, decision, show } from "@/generated/routes/tracking";
import { formatDate, formatDateTime } from "@/lib/datetime";
import { TicketStatusBadge } from "../vendor/tickets/_components/ticket-status-badge";

type Row = { label: string; value: string };

type TicketView = {
  number: string;
  status: string;
  status_label: string;
  step: number | null;
  steps: string[];
  on_hold: boolean;
  problem: string;
  service_type: string;
  items: { label: string; problem: string | null }[];
  details: Row[];
  received_on: string;
  expected_delivery_on: string | null;
  estimate: string | null;
  amount_due: string | null;
  can_decide: boolean;
  decision: string | null;
  can_request_callback: boolean;
  callback_pending: boolean;
  notes: { id: number; note: string; at: string }[];
  history: { id: number; status: string; at: string }[];
};

type Props = {
  assistantUrl: string | null;
  chatUrl: string | null;
  token: string;
  locale: "en" | "ar";
  copy: Record<string, string>;
  shop: {
    color: string;
    website: string | null;
    name: string;
    phone: string | null;
    address: string | null;
    logo: string | null;
  };
  ticket: TicketView;
};

function Fact({ label, value }: { label: string; value: string | null }) {
  if (!value) {
    return null;
  }

  return (
    <div className="flex justify-between gap-4 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-end font-medium">{value}</span>
    </div>
  );
}

function Progress({ ticket, title }: { ticket: TicketView; title: string }) {
  if (ticket.step === null) {
    return null;
  }

  return (
    <div className="flex flex-col gap-2">
      <p className="text-muted-foreground text-xs">{title}</p>
      <ol className="flex gap-1" aria-label={title}>
        {ticket.steps.map((label, index) => (
          <li
            aria-current={index + 1 === ticket.step ? "step" : undefined}
            className={`h-2 flex-1 rounded-full ${index + 1 <= (ticket.step ?? 0) ? "bg-primary" : "bg-muted"}`}
            key={label}
            title={label}
          />
        ))}
      </ol>
    </div>
  );
}

type Actions = { token: string; locale: Props["locale"]; copy: Props["copy"] };

function DecisionForm({
  ticket,
  copy,
  token,
  locale,
}: { ticket: TicketView } & Actions) {
  if (ticket.decision === "approved" || ticket.decision === "rejected") {
    return (
      <p className="bg-muted rounded-md p-3 text-sm">{copy[ticket.decision]}</p>
    );
  }

  if (!ticket.can_decide) {
    return null;
  }

  return (
    <Form
      {...decision.form(token, { query: { lang: locale } })}
      className="flex flex-col gap-3 border-t pt-3"
    >
      {({ processing, errors }) => (
        <>
          <p className="font-medium text-sm">{copy.decision_title}</p>
          <Field data-invalid={errors.reason ? true : undefined}>
            <FieldLabel htmlFor="reason">{copy.decline_reason}</FieldLabel>
            <Textarea id="reason" maxLength={500} name="reason" rows={2} />
            <FieldError>{errors.reason ?? errors.decision}</FieldError>
          </Field>
          <div className="flex gap-2">
            <Button
              disabled={processing}
              name="decision"
              type="submit"
              value="approved"
            >
              {copy.approve}
            </Button>
            <Button
              disabled={processing}
              name="decision"
              type="submit"
              value="rejected"
              variant="outline"
            >
              {copy.decline}
            </Button>
          </div>
        </>
      )}
    </Form>
  );
}

function CallbackForm({
  ticket,
  copy,
  token,
  locale,
}: { ticket: TicketView } & Actions) {
  if (ticket.callback_pending) {
    return (
      <p className="bg-muted rounded-md p-3 text-sm">
        {copy.callback_pending}
      </p>
    );
  }

  if (!ticket.can_request_callback) {
    return null;
  }

  return (
    <Form
      {...callback.form(token, { query: { lang: locale } })}
      className="flex flex-col gap-3 border-t pt-3"
    >
      {({ processing, errors }) => (
        <>
          <p className="font-medium text-sm">{copy.callback_title}</p>
          <Field data-invalid={errors.note ? true : undefined}>
            <FieldLabel htmlFor="note">{copy.callback_note}</FieldLabel>
            <Textarea id="note" maxLength={500} name="note" rows={2} />
            <FieldError>{errors.note}</FieldError>
          </Field>
          <Button
            className="self-start"
            disabled={processing}
            type="submit"
            variant="outline"
          >
            {copy.callback_submit}
          </Button>
        </>
      )}
    </Form>
  );
}

export default function Tracking({
  assistantUrl,
  chatUrl,
  token,
  locale,
  copy,
  shop,
  ticket,
}: Props) {
  const otherLocale = locale === "ar" ? "en" : "ar";
  const actions = { copy, locale, token };

  return (
    <div
      className="bg-muted/40 flex min-h-svh justify-center p-4"
      dir={locale === "ar" ? "rtl" : "ltr"}
      lang={locale}
    >
      <Head title={`${copy.title} · ${ticket.number}`} />
      <main className="flex w-full max-w-md flex-col gap-4">
        {assistantUrl && <a className="rounded-lg border p-3 text-center font-medium" href={assistantUrl}>{locale === "ar" ? "المساعد الذكي" : "AI assistant"}</a>}
        {chatUrl && <a className="rounded-lg border p-3 text-center font-medium" href={chatUrl}>{locale === "ar" ? "مراسلة المتجر" : "Message the shop"}</a>}
        <header className="flex items-center justify-between gap-3">
          <div className="flex items-center gap-3">
            {shop.logo && (
              <img
                alt=""
                className="size-10 object-contain"
                height={40}
                src={shop.logo}
                width={40}
              />
            )}
            <div>
              <h1 className="font-semibold" style={{ color: shop.color }}>{shop.name}</h1>
              {shop.website && <a href={shop.website} rel="noreferrer" className="text-sm underline">{shop.website}</a>}
              <p className="text-muted-foreground text-sm">{copy.title}</p>
            </div>
          </div>
          <Link
            className="text-sm underline"
            href={show.url(token, { query: { lang: otherLocale } })}
          >
            {copy.language}
          </Link>
        </header>

        <Card>
          <CardContent className="flex flex-col gap-3 p-4">
            <div className="flex items-center justify-between gap-2">
              <span className="font-semibold">
                {copy.ticket} {ticket.number}
              </span>
              <TicketStatusBadge
                label={ticket.status_label}
                status={ticket.status}
              />
            </div>
            <Progress ticket={ticket} title={copy.progress} />
            {ticket.on_hold && (
              <p className="bg-muted rounded-md p-3 text-sm">{copy.on_hold}</p>
            )}
            <div className="flex flex-col gap-1 border-t pt-3">
              <p className="text-muted-foreground text-xs">{copy.items}</p>
              {ticket.items.map((item) => (
                <div className="text-sm" key={item.label}>
                  <p className="font-medium">{item.label}</p>
                  {item.problem && (
                    <p className="text-muted-foreground">{item.problem}</p>
                  )}
                </div>
              ))}
            </div>
            <Fact
              label={copy.received_on}
              value={formatDate(ticket.received_on)}
            />
            <Fact
              label={copy.expected}
              value={
                ticket.expected_delivery_on
                  ? formatDate(ticket.expected_delivery_on)
                  : null
              }
            />
            {ticket.details.map((row) => (
              <Fact key={row.label} label={row.label} value={row.value} />
            ))}
            <Fact label={copy.estimate} value={ticket.estimate} />
            <Fact label={copy.amount_due} value={ticket.amount_due} />
            <DecisionForm ticket={ticket} {...actions} />
            {ticket.notes.length > 0 && (
              <div className="flex flex-col gap-2 border-t pt-3">
                <p className="text-muted-foreground text-xs">{copy.notes}</p>
                {ticket.notes.map((entry) => (
                  <div key={entry.id}>
                    <p className="text-sm whitespace-pre-line">{entry.note}</p>
                    <p className="text-muted-foreground text-xs">
                      {formatDateTime(entry.at)}
                    </p>
                  </div>
                ))}
              </div>
            )}
            {ticket.history.length > 0 && (
              <div className="flex flex-col gap-1 border-t pt-3">
                <p className="text-muted-foreground text-xs">{copy.history}</p>
                <ol className="flex flex-col gap-1 text-sm">
                  {ticket.history.map((entry) => (
                    <li className="flex justify-between gap-4" key={entry.id}>
                      <span>{entry.status}</span>
                      <span className="text-muted-foreground text-xs">
                        {formatDateTime(entry.at)}
                      </span>
                    </li>
                  ))}
                </ol>
              </div>
            )}
            <CallbackForm ticket={ticket} {...actions} />
          </CardContent>
        </Card>

        {shop.phone && (
          <p className="text-muted-foreground text-center text-sm">
            {copy.contact}:{" "}
            <a className="underline" dir="ltr" href={`tel:${shop.phone}`}>
              {shop.phone}
            </a>
          </p>
        )}
      </main>
    </div>
  );
}
