import { Form, Head, Link } from "@inertiajs/react";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { Field, FieldError, FieldLabel } from "@/components/shadcn/ui/field";
import { Input } from "@/components/shadcn/ui/input";
import { Textarea } from "@/components/shadcn/ui/textarea";
import { callback, decision, show, verify } from "@/generated/routes/qr";
import { formatDate, formatDateTime } from "@/lib/datetime";
import { TicketStatusBadge } from "../vendor/tickets/_components/ticket-status-badge";

type Visit = {
  number: string;
  status: string;
  status_label: string;
  step: number | null;
  problem: string;
  received_on: string;
  expected_delivery_on: string | null;
  estimate: string | null;
  amount_due: string | null;
  can_decide: boolean;
  decision: string | null;
  can_request_callback: boolean;
  callback_pending: boolean;
  notes: { id: number; note: string; at: string }[];
  history: { status: string; at: string }[];
};

type Props = {
  token: string;
  locale: "en" | "ar";
  copy: Record<string, string>;
  shop: {
    name: string;
    phone: string | null;
    address: string | null;
    logo: string | null;
  };
  device: { code: string; label: string };
  verified: boolean;
  visits: Visit[];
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

type Actions = { token: string; locale: Props["locale"] };

function DecisionForm({
  visit,
  copy,
  token,
  locale,
}: { visit: Visit; copy: Props["copy"] } & Actions) {
  if (visit.decision === "approved" || visit.decision === "rejected") {
    return (
      <p className="bg-muted rounded-md p-3 text-sm">{copy[visit.decision]}</p>
    );
  }

  if (!visit.can_decide) {
    return null;
  }

  return (
    <Form
      {...decision.form(
        { number: visit.number, token },
        { query: { lang: locale } }
      )}
      className="flex flex-col gap-3 border-t pt-3"
    >
      {({ processing, errors }) => (
        <>
          <p className="font-medium text-sm">{copy.decision_title}</p>
          <Field data-invalid={errors.reason ? true : undefined}>
            <FieldLabel htmlFor={`reason-${visit.number}`}>
              {copy.decline_reason}
            </FieldLabel>
            <Textarea
              id={`reason-${visit.number}`}
              maxLength={500}
              name="reason"
              rows={2}
            />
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
  visit,
  copy,
  token,
  locale,
}: { visit: Visit; copy: Props["copy"] } & Actions) {
  if (visit.callback_pending) {
    return (
      <p className="bg-muted rounded-md p-3 text-sm">
        {copy.callback_pending}
      </p>
    );
  }

  if (!visit.can_request_callback) {
    return null;
  }

  return (
    <Form
      {...callback.form(
        { number: visit.number, token },
        { query: { lang: locale } }
      )}
      className="flex flex-col gap-3 border-t pt-3"
    >
      {({ processing, errors }) => (
        <>
          <p className="font-medium text-sm">{copy.callback_title}</p>
          <Field data-invalid={errors.note ? true : undefined}>
            <FieldLabel htmlFor={`note-${visit.number}`}>
              {copy.callback_note}
            </FieldLabel>
            <Textarea
              id={`note-${visit.number}`}
              maxLength={500}
              name="note"
              rows={2}
            />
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

function VisitCard({
  visit,
  copy,
  token,
  locale,
}: { visit: Visit; copy: Props["copy"] } & Actions) {
  return (
    <Card>
      <CardContent className="flex flex-col gap-3 p-4">
        <div className="flex items-center justify-between gap-2">
          <span className="font-semibold">
            {copy.ticket} {visit.number}
          </span>
          <TicketStatusBadge label={visit.status_label} status={visit.status} />
        </div>
        <Fact label={copy.problem} value={visit.problem} />
        <Fact label={copy.received_on} value={formatDate(visit.received_on)} />
        <Fact
          label={copy.expected}
          value={
            visit.expected_delivery_on
              ? formatDate(visit.expected_delivery_on)
              : null
          }
        />
        <Fact label={copy.estimate} value={visit.estimate} />
        <Fact label={copy.amount_due} value={visit.amount_due} />
        <DecisionForm copy={copy} locale={locale} token={token} visit={visit} />
        {visit.notes.length > 0 && (
          <div className="flex flex-col gap-2 border-t pt-3">
            <p className="text-muted-foreground text-xs">{copy.notes}</p>
            {visit.notes.map((entry) => (
              <div key={entry.id}>
                <p className="text-sm whitespace-pre-line">{entry.note}</p>
                <p className="text-muted-foreground text-xs">
                  {formatDateTime(entry.at)}
                </p>
              </div>
            ))}
          </div>
        )}
        {visit.history.length > 0 && (
          <div className="flex flex-col gap-1 border-t pt-3">
            <p className="text-muted-foreground text-xs">{copy.history}</p>
            <ol className="flex flex-col gap-1 text-sm">
              {visit.history.map((entry) => (
                <li className="flex justify-between gap-4" key={entry.at}>
                  <span>{entry.status}</span>
                  <span className="text-muted-foreground text-xs">
                    {formatDateTime(entry.at)}
                  </span>
                </li>
              ))}
            </ol>
          </div>
        )}
        <CallbackForm copy={copy} locale={locale} token={token} visit={visit} />
      </CardContent>
    </Card>
  );
}

export default function DeviceStatus({
  token,
  locale,
  copy,
  shop,
  device,
  verified,
  visits,
}: Props) {
  const otherLocale = locale === "ar" ? "en" : "ar";

  return (
    <div
      className="bg-muted/40 flex min-h-svh justify-center p-4"
      dir={locale === "ar" ? "rtl" : "ltr"}
      lang={locale}
    >
      <Head title={copy.title} />
      <main className="flex w-full max-w-md flex-col gap-4">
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
              <h1 className="font-semibold">{shop.name}</h1>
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
          <CardContent className="p-4">
            <p className="font-mono text-lg font-bold">{device.code}</p>
            <p className="text-muted-foreground text-sm">{device.label}</p>
          </CardContent>
        </Card>

        {verified &&
          visits.length > 0 &&
          visits.map((visit) => (
            <VisitCard
              copy={copy}
              key={visit.number}
              locale={locale}
              token={token}
              visit={visit}
            />
          ))}
        {verified && visits.length === 0 && (
          <p className="text-muted-foreground text-sm">{copy.no_visits}</p>
        )}
        {!verified && (
          <Card>
            <CardContent className="flex flex-col gap-4 p-4">
              <div>
                <h2 className="font-semibold">{copy.verify_title}</h2>
                <p className="text-muted-foreground text-sm">
                  {copy.verify_help}
                </p>
              </div>
              <Form
                {...verify.form(token, { query: { lang: locale } })}
                className="flex flex-col gap-4"
              >
                {({ processing, errors }) => (
                  <>
                    <Field data-invalid={errors.phone ? true : undefined}>
                      <FieldLabel htmlFor="phone">{copy.phone}</FieldLabel>
                      <Input
                        aria-invalid={Boolean(errors.phone)}
                        autoComplete="tel"
                        dir="ltr"
                        id="phone"
                        inputMode="tel"
                        name="phone"
                        required
                        type="tel"
                      />
                      <FieldError>{errors.phone}</FieldError>
                    </Field>
                    <Button disabled={processing} type="submit">
                      {copy.submit}
                    </Button>
                  </>
                )}
              </Form>
            </CardContent>
          </Card>
        )}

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
