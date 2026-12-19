import { Link } from "@inertiajs/react";
import { Badge } from "@/components/shadcn/ui/badge";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/shadcn/ui/table";
import { formatDate } from "@/lib/datetime";

export type SubscriptionSummary = {
  plan: string;
  offer: string | null;
  monthly_amount: string;
  currency: string;
  starts_on: string;
  trial_ends_on: string | null;
  in_trial: boolean;
  renews_on: string;
  covered_until: string | null;
  grace_days: number;
  grace_ends_on: string;
  max_users: number;
  max_roles: number;
  features: string[];
};

type Limit = { used: number; max: number | null };

export type PlanUsage = { users: Limit; roles: Limit };

const usageText = ({ used, max }: Limit) =>
  max === null
    ? `${used} used`
    : `${used} of ${max} · ${Math.max(max - used, 0)} left`;

export type Payment = {
  uuid: string;
  receipt_number: string;
  amount: string;
  currency: string;
  paid_on: string;
  method: string;
  reference: string | null;
  period_from: string;
  period_to: string;
  recorded_by: string | null;
};

const FEATURE_LABELS: Record<string, string> = {
  custom_branding: "Custom branding",
  reports: "Reports",
  sms: "SMS",
  whatsapp: "WhatsApp",
};

function Stat({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex flex-col gap-1">
      <span className="text-muted-foreground text-xs">{label}</span>
      <span className="font-semibold">{value}</span>
    </div>
  );
}

export function SubscriptionCard({
  subscription,
  usage,
}: {
  subscription: SubscriptionSummary;
  /** Users and roles used against the plan; replaces the plain limits. */
  usage?: PlanUsage;
}) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Subscription</CardTitle>
        <CardDescription>
          {subscription.plan}
          {subscription.offer ? ` · offer: ${subscription.offer}` : ""}
          {subscription.in_trial && subscription.trial_ends_on
            ? ` · trial until ${formatDate(subscription.trial_ends_on)}`
            : ""}
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-4">
        <div className="grid grid-cols-2 gap-4 md:grid-cols-3">
          <Stat
            label="Monthly charge"
            value={`${subscription.currency} ${subscription.monthly_amount}`}
          />
          <Stat label="Start date" value={formatDate(subscription.starts_on)} />
          <Stat
            label={subscription.in_trial ? "Trial covers until" : "Paid until"}
            value={
              subscription.covered_until
                ? formatDate(subscription.covered_until)
                : "Not paid yet"
            }
          />
          <Stat
            label={
              subscription.covered_until
                ? "Next payment due"
                : "First payment due"
            }
            value={formatDate(subscription.renews_on)}
          />
          <Stat
            label="Grace period ends"
            value={formatDate(subscription.grace_ends_on)}
          />
          {usage ? (
            <>
              <Stat label="Staff users" value={usageText(usage.users)} />
              <Stat label="Roles" value={usageText(usage.roles)} />
            </>
          ) : (
            <Stat
              label="Limits"
              value={`${subscription.max_users} users · ${subscription.max_roles} roles`}
            />
          )}
        </div>
        {subscription.features.length > 0 ? (
          <div className="flex flex-wrap gap-2">
            {subscription.features.map((feature) => (
              <Badge key={feature} variant="secondary">
                {FEATURE_LABELS[feature] ?? feature}
              </Badge>
            ))}
          </div>
        ) : null}
      </CardContent>
    </Card>
  );
}

export function PaymentsTable({
  payments,
  receiptUrl,
}: {
  payments: Payment[];
  receiptUrl: (payment: Payment) => string;
}) {
  return (
    <Card>
      <CardHeader>
        <CardTitle>Payments</CardTitle>
      </CardHeader>
      <CardContent>
        {payments.length === 0 ? (
          <p className="text-muted-foreground text-sm">
            No payments recorded yet.
          </p>
        ) : (
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Receipt</TableHead>
                <TableHead>Paid on</TableHead>
                <TableHead>Period</TableHead>
                <TableHead>Method</TableHead>
                <TableHead className="text-end">Amount</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {payments.map((payment) => (
                <TableRow key={payment.uuid}>
                  <TableCell>
                    <Link className="underline" href={receiptUrl(payment)}>
                      {payment.receipt_number}
                    </Link>
                  </TableCell>
                  <TableCell>{formatDate(payment.paid_on)}</TableCell>
                  <TableCell>
                    {formatDate(payment.period_from)} –{" "}
                    {formatDate(payment.period_to)}
                  </TableCell>
                  <TableCell>
                    {payment.method}
                    {payment.reference ? ` · ${payment.reference}` : ""}
                  </TableCell>
                  <TableCell className="text-end">
                    {payment.currency} {payment.amount}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      </CardContent>
    </Card>
  );
}
