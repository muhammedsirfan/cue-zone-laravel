import { router } from "@inertiajs/react";
import { useState } from "react";
import { Alert, AlertDescription } from "@/components/shadcn/ui/alert";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XFormConditional } from "@/components/x/form/components/x-form-conditional";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXField } from "@/components/x/form/use-x-field";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { lookup } from "@/generated/routes/vendor/customers";
import { create, index, store } from "@/generated/routes/vendor/tickets";
import {
  blankAnswers,
  type FieldSchema,
  TemplateField,
} from "./_components/template-field";

type Option = { label: string; value: string };

type KnownDevice = {
  uuid: string;
  code: string;
  label: string;
  customer: { name: string; phone: string; email: string | null };
  open_ticket: string | null;
};

type Props = {
  templates: Option[];
  template: { uuid: string; name: string; fields: FieldSchema[] } | null;
  device: KnownDevice | null;
  staff: Option[];
  canOverride: boolean;
  priorities: Option[];
};

type TicketValues = {
  template_id: string;
  customer: { name: string; phone: string; email: string };
  device_id: string;
  device: Record<string, unknown>;
  visit: Record<string, unknown>;
  problem: string;
  assigned_to: string;
  expected_delivery_on: string;
  priority: string;
  allow_second_open: boolean;
};

export default function CreateTicket({
  templates,
  template,
  device,
  staff,
  canOverride,
  priorities,
}: Props) {
  const breadcrumbs = [
    { href: index.url(), label: "Tickets" },
    { label: "New ticket" },
  ];

  if (template === null) {
    return (
      <XPage breadcrumbs={breadcrumbs}>
        <p className="text-muted-foreground mb-4">What is being booked in?</p>
        {templates.length === 0 && (
          <Alert>
            <AlertDescription>
              No active service templates. Ask the Vendor Admin to add one.
            </AlertDescription>
          </Alert>
        )}
        <div className="grid gap-3 md:grid-cols-3">
          {templates.map((item) => (
            <Card
              className="hover:bg-muted cursor-pointer transition-colors"
              key={item.value}
              onClick={() =>
                router.get(create.url({ query: { template: item.value } }))
              }
            >
              <CardContent className="font-medium">{item.label}</CardContent>
            </Card>
          ))}
        </div>
      </XPage>
    );
  }

  const deviceFields = template.fields.filter(
    (field) => field.scope === "device"
  );
  const visitFields = template.fields.filter(
    (field) => field.scope === "visit"
  );

  const defaults: TicketValues = {
    allow_second_open: false,
    assigned_to: "",
    customer: device
      ? { ...device.customer, email: device.customer.email ?? "" }
      : { email: "", name: "", phone: "" },
    device: blankAnswers(template.fields, "device"),
    device_id: device?.uuid ?? "",
    expected_delivery_on: "",
    priority: "normal",
    problem: "",
    template_id: template.uuid,
    visit: blankAnswers(template.fields, "visit"),
  };

  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XForm<TicketValues>
        action={store.url()}
        defaultValues={defaults}
        method="post"
        submitLabel="Raise ticket"
        title={`New ticket · ${template.name}`}
        transform={(data) => ({
          ...data,
          assigned_to: data.assigned_to || null,
          device: data.device_id ? {} : data.device,
          device_id: data.device_id || null,
          expected_delivery_on: data.expected_delivery_on || null,
        })}
      >
        <XFormSection
          description="Search by phone first: a returning customer's devices are offered below."
          title="Customer"
        >
          <CustomerLookup locked={device !== null} />
          <XFormInput label="Name" name="customer.name" required />
          <XFormInput label="Email" name="customer.email" type="email" />
        </XFormSection>

        <XFormSection title="Device">
          {device ? (
            <p className="col-span-full text-sm">
              {device.code} · {device.label}
              {device.open_ticket && (
                <span className="text-destructive ms-2">
                  Already open on {device.open_ticket}
                </span>
              )}
            </p>
          ) : (
            <XFormConditional
              when={(data) => !(data as TicketValues).device_id}
            >
              {deviceFields.map((field) => (
                <TemplateField field={field} key={field.uuid} />
              ))}
            </XFormConditional>
          )}
        </XFormSection>

        <XFormSection title="This visit">
          <XFormTextArea
            label="Problem reported"
            name="problem"
            required
            wrapperClassName="col-span-full"
          />
          {visitFields.map((field) => (
            <TemplateField field={field} key={field.uuid} />
          ))}
          <XFormDropdown
            clearable
            label="Assign to"
            name="assigned_to"
            options={staff}
          />
          <XFormDropdown label="Priority" name="priority" options={priorities} />
          <XFormDatePicker
            futureOnly
            label="Promised delivery"
            name="expected_delivery_on"
          />
          {canOverride && (
            <XFormSwitch
              description="Only when this device already has an open ticket and a second job is genuinely separate."
              label="Allow a second open ticket"
              name="allow_second_open"
            />
          )}
        </XFormSection>
      </XForm>
    </XPage>
  );
}

type LookupDevice = { uuid: string; label: string; template: string | null };

function CustomerLookup({ locked }: { locked: boolean }) {
  const phone = useXField<string>("customer.phone");
  const name = useXField<string>("customer.name");
  const email = useXField<string>("customer.email");
  const [devices, setDevices] = useState<Option[] | null>(null);
  const [searching, setSearching] = useState(false);

  const search = async () => {
    setSearching(true);

    try {
      const response = await fetch(
        lookup.url({ query: { phone: phone.value ?? "" } }),
        { credentials: "same-origin", headers: { Accept: "application/json" } }
      );
      const { customer } = (await response.json()) as {
        customer: {
          name: string;
          email: string | null;
          devices: LookupDevice[];
        } | null;
      };

      if (customer === null) {
        setDevices([]);

        return;
      }

      name.setValue(customer.name);
      email.setValue(customer.email ?? "");
      setDevices(
        customer.devices.map(({ uuid, label }) => ({ label, value: uuid }))
      );
    } finally {
      setSearching(false);
    }
  };

  return (
    <>
      <div className="flex items-end gap-2">
        <XFormInput
          disabled={locked}
          label="Phone"
          name="customer.phone"
          required
          type="tel"
          wrapperClassName="flex-1"
        />
        {!locked && (
          <Button
            disabled={searching || (phone.value ?? "").length < 6}
            onClick={search}
            type="button"
            variant="outline"
          >
            Find
          </Button>
        )}
      </div>
      {devices !== null && devices.length === 0 && (
        <p className="text-muted-foreground col-span-full text-sm">
          New customer: fill in their details.
        </p>
      )}
      {devices !== null && devices.length > 0 && (
        <XFormDropdown
          clearable
          description="Pick a known device, or leave empty to book in a new one."
          label="Their devices"
          name="device_id"
          options={devices}
        />
      )}
    </>
  );
}
