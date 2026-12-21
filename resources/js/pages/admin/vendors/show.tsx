import { router } from "@inertiajs/react";
import { Ban, Pencil, PlayCircle, Wallet } from "lucide-react";
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
  AlertDialogTrigger,
} from "@/components/shadcn/ui/alert-dialog";
import { Button } from "@/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXFormSheet, XFormSheet } from "@/components/x/form/x-form-sheet";
import { XPage } from "@/components/x/page/x-page";
import {
  index,
  reactivate,
  suspend,
  update,
} from "@/generated/routes/admin/vendors";
import {
  receipt,
  store as storePayment,
} from "@/generated/routes/admin/vendors/payments";
import { formatDate } from "@/lib/datetime";
import {
  type Payment,
  PaymentsTable,
  type PlanUsage,
  SubscriptionCard,
  type SubscriptionSummary,
} from "@/pages/billing/_components/billing-cards";
import { VendorDetailsFields } from "./_components/vendor-details-fields";
import { VendorStatusBadge } from "./_components/vendor-status-badge";

type Option = { label: string; value: string };

type Vendor = {
  uuid: string;
  name: string;
  industry: string | null;
  industry_id: string | null;
  contact_name: string | null;
  email: string | null;
  phone: string | null;
  address: string | null;
  country_code: string;
  currency: string;
  timezone: string;
  status: string;
  status_label: string;
  suspended_reason: string | null;
  users_count: number;
  created_at: string | null;
};

type Props = {
  inviteUrl: string | null;
  vendor: Vendor;
  subscription: SubscriptionSummary | null;
  usage: PlanUsage;
  payments: Payment[];
  industries: Option[];
  paymentMethods: Option[];
  today: string;
};

type DetailsValues = Record<string, string>;
type PaymentValues = {
  amount: string;
  paid_on: string;
  method: string;
  reference: string;
  notes: string;
};

function businessNote(vendor: Vendor): string {
  if (vendor.suspended_reason === "manual") {
    return "Suspended by the Super Admin.";
  }
  if (vendor.suspended_reason === "non_payment") {
    return "Suspended for non-payment; recording a payment reopens it.";
  }

  return vendor.created_at ? `Onboarded ${formatDate(vendor.created_at)}` : "";
}

function Row({ label, value }: { label: string; value: string | null }) {
  return (
    <div className="flex justify-between gap-4 py-1.5 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <span className="text-end font-medium">{value || "—"}</span>
    </div>
  );
}

export default function VendorShow({
  inviteUrl,
  vendor,
  subscription,
  usage,
  payments,
  industries,
  paymentMethods,
  today,
}: Props) {
  const details = useXFormSheet<DetailsValues>();
  const pay = useXFormSheet<PaymentValues>();
  const isSuspended = vendor.status === "suspended";

  return (
    <XPage
      actions={
        <div className="flex flex-wrap gap-2">
          {inviteUrl && <Button render={<a href={inviteUrl} />} variant="outline">Admin invitation</Button>}
          <Button
            onClick={() =>
              details.openSheet({
                address: vendor.address ?? "",
                contact_name: vendor.contact_name ?? "",
                country_code: vendor.country_code,
                currency: vendor.currency,
                email: vendor.email ?? "",
                grace_days: String(subscription?.grace_days ?? 7),
                industry_id: vendor.industry_id ?? "",
                name: vendor.name,
                phone: vendor.phone ?? "",
                timezone: vendor.timezone,
              })
            }
            variant="outline"
          >
            <Pencil /> Edit
          </Button>
          <AlertDialog>
            <AlertDialogTrigger
              render={
                <Button variant={isSuspended ? "outline" : "destructive"}>
                  {isSuspended ? <PlayCircle /> : <Ban />}
                  {isSuspended ? "Reactivate" : "Suspend"}
                </Button>
              }
            />
            <AlertDialogContent>
              <AlertDialogHeader>
                <AlertDialogTitle>
                  {isSuspended
                    ? `Reactivate ${vendor.name}?`
                    : `Suspend ${vendor.name}?`}
                </AlertDialogTitle>
                <AlertDialogDescription>
                  {isSuspended
                    ? "Their users can sign in again. The status follows their payments from now on."
                    : "Their users are signed out and cannot sign in until you reactivate the vendor. No data is deleted."}
                </AlertDialogDescription>
              </AlertDialogHeader>
              <AlertDialogFooter>
                <AlertDialogCancel>Cancel</AlertDialogCancel>
                <AlertDialogAction
                  onClick={() =>
                    router.patch(
                      isSuspended
                        ? reactivate(vendor.uuid).url
                        : suspend(vendor.uuid).url
                    )
                  }
                >
                  {isSuspended ? "Reactivate" : "Suspend"}
                </AlertDialogAction>
              </AlertDialogFooter>
            </AlertDialogContent>
          </AlertDialog>
          {subscription ? (
            <Button
              onClick={() =>
                pay.openSheet({
                  amount: subscription.monthly_amount,
                  method: "bank_transfer",
                  notes: "",
                  paid_on: today,
                  reference: "",
                })
              }
            >
              <Wallet /> Mark as paid
            </Button>
          ) : null}
        </div>
      }
      badges={
        <VendorStatusBadge label={vendor.status_label} status={vendor.status} />
      }
      breadcrumbs={[
        { href: index.url(), label: "Vendors" },
        { label: vendor.name },
      ]}
    >
      <XFormSheet
        action={update(vendor.uuid).url}
        method="put"
        sheet={details.sheet}
        size="lg"
        title="Edit vendor"
        transform={(data) => ({
          ...data,
          industry_id: data.industry_id || null,
        })}
      >
        <VendorDetailsFields industries={industries} />
        <XFormInput
          label="Grace days after the due date"
          min={0}
          name="grace_days"
          required
          type="number"
        />
      </XFormSheet>

      <XFormSheet
        action={storePayment(vendor.uuid).url}
        description={
          subscription
            ? `Covers one month from ${formatDate(subscription.renews_on)}. The next due date moves forward one month.`
            : undefined
        }
        method="post"
        sheet={pay.sheet}
        submitLabel="Mark as paid"
        title="Record payment"
      >
        <XFormInput
          inputMode="decimal"
          label={`Amount (${subscription?.currency ?? ""})`}
          name="amount"
          required
          type="number"
        />
        <XFormDatePicker label="Paid on" name="paid_on" required />
        <XFormDropdown
          label="Method"
          name="method"
          options={paymentMethods}
          required
        />
        <XFormInput label="Reference (optional)" name="reference" />
        <XFormTextArea
          label="Notes"
          name="notes"
          wrapperClassName="col-span-full"
        />
      </XFormSheet>

      <div className="grid gap-4 lg:grid-cols-3">
        <Card>
          <CardHeader>
            <CardTitle>Business</CardTitle>
            <CardDescription>{businessNote(vendor)}</CardDescription>
          </CardHeader>
          <CardContent className="divide-y">
            <Row label="Industry" value={vendor.industry} />
            <Row label="Contact" value={vendor.contact_name} />
            <Row label="Email" value={vendor.email} />
            <Row label="Phone" value={vendor.phone} />
            <Row label="Country" value={vendor.country_code} />
            <Row label="Time zone" value={vendor.timezone} />
            <Row label="Users" value={String(vendor.users_count)} />
            <Row label="Address" value={vendor.address} />
          </CardContent>
        </Card>

        <div className="flex flex-col gap-4 lg:col-span-2">
          {subscription ? (
            <SubscriptionCard subscription={subscription} usage={usage} />
          ) : null}
          <PaymentsTable
            payments={payments}
            receiptUrl={(payment) => receipt([vendor.uuid, payment.uuid]).url}
          />
        </div>
      </div>
    </XPage>
  );
}
