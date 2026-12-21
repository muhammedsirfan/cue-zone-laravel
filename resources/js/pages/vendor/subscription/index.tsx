import { router } from "@inertiajs/react";
import { CreditCard } from "lucide-react";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XPage } from "@/components/x/page/x-page";
import { pay, receipt } from "@/generated/routes/vendor/subscription";
import {
  type Payment,
  PaymentsTable,
  type PlanUsage,
  SubscriptionCard,
  type SubscriptionSummary,
} from "@/pages/billing/_components/billing-cards";

type Props = {
  consumption: {includedChats: number; includedMinutes: number; since: string; calls: number; minutes: number; chats: number; balance: number};
  plans: {uuid: string; name: string; current: boolean; price: string; limit: number; features: string[]}[];
  status: string;
  status_label: string;
  subscription: SubscriptionSummary | null;
  usage: PlanUsage;
  payments: Payment[];
  howToPay: string;
  canPayOnline: boolean;
};

export default function MySubscription({
  plans,
  consumption,
  status,
  status_label,
  subscription,
  usage,
  payments,
  howToPay,
  canPayOnline,
}: Props) {
  return (
    <XPage
      actions={
        canPayOnline && (
          <Button onClick={() => router.post(pay.url())}>
            <CreditCard /> Pay one month now
          </Button>
        )
      }
      badges={
        <Badge variant={status === "overdue" ? "destructive" : "secondary"}>
          {status_label}
        </Badge>
      }
      breadcrumbs={[{ label: "My subscription" }]}
    >
      <div className="flex flex-col gap-4">
        {subscription ? (
          <SubscriptionCard subscription={subscription} usage={usage} />
        ) : (
          <p className="text-muted-foreground text-sm">
            No subscription is set up yet. Contact QUE ZONE support.
          </p>
        )}
        <Card>
          <CardHeader>
            <CardTitle>How to pay</CardTitle>
          </CardHeader>
          <CardContent className="text-sm">{howToPay}</CardContent>
        </Card>
        <Card>
          <CardHeader><CardTitle>Assistant usage since {consumption.since}</CardTitle></CardHeader>
          <CardContent className="text-sm">
            <p>{consumption.chats} chats, {consumption.calls} calls and {consumption.minutes} billed minutes</p>
            <p>{consumption.includedChats} chats and {consumption.includedMinutes} minutes included per period</p>
            <p>{consumption.balance} prepaid credits available</p>
          </CardContent>
        </Card>
        <div className="grid gap-4 md:grid-cols-3">
          {plans.map(plan => (
            <Card key={plan.uuid}>
              <CardHeader><CardTitle>{plan.name} {plan.current && <Badge>Current</Badge>}</CardTitle></CardHeader>
              <CardContent className="space-y-2 text-sm">
                <p>From {plan.price} per month</p>
                <p>Up to {plan.limit} users</p>
                <p>{plan.features.join(", ")}</p>
              </CardContent>
            </Card>
          ))}
        </div>
        <PaymentsTable
          payments={payments}
          receiptUrl={(payment) => receipt(payment.uuid).url}
        />
      </div>
    </XPage>
  );
}
