import { IntakeSignature } from "@/components/project/intake-signature";
import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import { Alert, AlertDescription } from "@/components/shadcn/ui/alert";
import { Button } from "@/components/shadcn/ui/button";
import { Card, CardContent } from "@/components/shadcn/ui/card";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormRepeater } from "@/components/x/form/components/x-form-repeater";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXField } from "@/components/x/form/use-x-field";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import { XPage } from "@/components/x/page/x-page";
import { lookup } from "@/generated/routes/vendor/customers";
import { create, index, show, store } from "@/generated/routes/vendor/tickets";
import {
  blankAnswers,
  CustomField,
  type FieldSchema,
} from "./_components/custom-field";
import {
  ItemFields,
  type ItemValues,
  NEW_ITEM,
} from "./_components/item-fields";

type Option = { label: string; value: string };

type Customer = {
  uuid: string;
  name: string;
  phone: string;
  email: string | null;
  preferred_language: string;
  recording_consent: boolean;
};

type Props = {
  booking: {uuid: string; name: string; phone: string; email: string | null; problem: string; address: string | null} | null;
  serviceTypes: Option[];
  serviceType: {
    uuid: string;
    name: string;
    item_identifier_label: string;
    fields: FieldSchema[];
  } | null;
  customer: Customer | null;
  staff: Option[];
  priorities: Option[];
  languages: Option[];
  maxItems: number;
};

type TicketValues = {
  service_type_id: string;
  customer: {
    name: string;
    phone: string;
    email: string;
    preferred_language: string;
    recording_consent: boolean;
  };
  items: ItemValues[];
  custom_fields: Record<string, unknown>;
  intake_note: string;
  intake_signature: string;
  assigned_to: string;
  expected_delivery_on: string;
  priority: string;
};

export default function CreateTicket({
  booking,
  serviceTypes,
  serviceType,
  customer,
  staff,
  priorities,
  languages,
  maxItems,
}: Props) {
  const breadcrumbs = [
    { href: index.url(), label: "Tickets" },
    { label: "New ticket" },
  ];

  if (serviceType === null) {
    return (
      <XPage breadcrumbs={breadcrumbs}>
        <p className="text-muted-foreground mb-4">What is being booked in?</p>
        {serviceTypes.length === 0 && (
          <Alert>
            <AlertDescription>
              No service types are switched on. Ask the Vendor Admin to add one.
            </AlertDescription>
          </Alert>
        )}
        <div className="grid gap-3 md:grid-cols-3">
          {serviceTypes.map((item) => (
            <Card
              className="hover:bg-muted cursor-pointer transition-colors"
              key={item.value}
              onClick={() =>
                router.get(
                  create.url({
                    query: { booking: booking?.uuid, customer: customer?.uuid, type: item.value },
                  })
                )
              }
            >
              <CardContent className="font-medium">{item.label}</CardContent>
            </Card>
          ))}
        </div>
      </XPage>
    );
  }

  const defaults: TicketValues = {
    assigned_to: "",
    custom_fields: blankAnswers(serviceType.fields),
    customer: customer
      ? {
          email: customer.email ?? "",
          name: customer.name,
          phone: customer.phone,
          preferred_language: customer.preferred_language,
          recording_consent: customer.recording_consent,
        }
      : {
          email: booking?.email ?? "",
          name: booking?.name ?? "",
          phone: booking?.phone ?? "",
          preferred_language: "en",
          recording_consent: false,
        },
    expected_delivery_on: "",
    intake_signature: "",
    intake_note: booking?.address ?? "",
    items: [{ ...NEW_ITEM, problem: booking?.problem ?? "" }],
    priority: "normal",
    service_type_id: serviceType.uuid,
  };

  return (
    <XPage breadcrumbs={breadcrumbs}>
      <XForm<TicketValues>
        action={store.url({ query: { booking: booking?.uuid } })}
        defaultValues={defaults}
        method="post"
        submitLabel="Raise ticket"
        title={`New ticket · ${serviceType.name}`}
        transform={(data) => ({
          ...data,
          assigned_to: data.assigned_to || null,
          expected_delivery_on: data.expected_delivery_on || null,
        })}
      >
        <XFormSection
          description="Search by phone first: a returning customer's details fill in."
          title="Customer"
        >
          <CustomerLookup />
          <XFormInput label="Name" name="customer.name" required />
          <XFormInput
            description="The tracking link is sent here."
            label="Email"
            name="customer.email"
            type="email"
          />
          <XFormDropdown
            label="Preferred language"
            name="customer.preferred_language"
            options={languages}
          />
          <XFormSwitch
            label="Agrees to calls being recorded"
            name="customer.recording_consent"
          />
        </XFormSection>

        <XFormSection
          description={`Everything brought in on this ticket, up to ${maxItems}. Say what is wrong with the first one.`}
          title="Items"
        >
          <XFormRepeater
            addButtonText="Add another item"
            defaultItem={NEW_ITEM}
            label="Items"
            maxItems={maxItems}
            minItems={1}
            name="items"
            wrapperClassName="col-span-full"
          >
            {(row) => (
              <ItemFields
                identifierLabel={serviceType.item_identifier_label}
                prefix={`items.${row}`}
                problemRequired={row === 0}
              />
            )}
          </XFormRepeater>
        </XFormSection>

        <XFormSection title="Job">
          {serviceType.fields.map((field) => (
            <CustomField field={field} key={field.uuid} />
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
            label="Promised by"
            name="expected_delivery_on"
          />
          <XFormTextArea
            description="For the team only. The customer never sees it."
            label="Intake note"
            name="intake_note"
            wrapperClassName="col-span-full"
          />
          <IntakeSignature />
        </XFormSection>
      </XForm>
    </XPage>
  );
}

type Recent = {
  uuid: string;
  number: string;
  item: string;
  status_label: string;
  open: boolean;
};

function CustomerLookup() {
  const phone = useXField<string>("customer.phone");
  const name = useXField<string>("customer.name");
  const email = useXField<string>("customer.email");
  const language = useXField<string>("customer.preferred_language");
  const consent = useXField<boolean>("customer.recording_consent");
  const [recent, setRecent] = useState<Recent[] | null>(null);
  const [searching, setSearching] = useState(false);

  const search = async () => {
    setSearching(true);

    try {
      const response = await fetch(
        lookup.url({ query: { phone: phone.value ?? "" } }),
        { credentials: "same-origin", headers: { Accept: "application/json" } }
      );
      const { customer } = (await response.json()) as {
        customer: (Omit<Customer, "uuid"> & { recent: Recent[] }) | null;
      };

      if (customer === null) {
        setRecent([]);

        return;
      }

      name.setValue(customer.name);
      email.setValue(customer.email ?? "");
      language.setValue(customer.preferred_language);
      consent.setValue(customer.recording_consent);
      setRecent(customer.recent);
    } finally {
      setSearching(false);
    }
  };

  return (
    <>
      <div className="flex items-end gap-2">
        <XFormInput
          label="Phone"
          name="customer.phone"
          required
          type="tel"
          wrapperClassName="flex-1"
        />
        <Button
          disabled={searching || (phone.value ?? "").length < 6}
          onClick={search}
          type="button"
          variant="outline"
        >
          Find
        </Button>
      </div>
      {recent !== null && recent.length === 0 && (
        <p className="text-muted-foreground col-span-full text-sm">
          New customer: fill in their details.
        </p>
      )}
      {recent !== null && recent.length > 0 && (
        <div className="col-span-full text-sm">
          <p className="text-muted-foreground mb-1">Recent tickets</p>
          <ul className="flex flex-col gap-1">
            {recent.map((ticket) => (
              <li key={ticket.uuid}>
                <Link className="underline" href={show.url(ticket.uuid)}>
                  {ticket.number}
                </Link>{" "}
                · {ticket.item} · {ticket.status_label}
              </li>
            ))}
          </ul>
        </div>
      )}
    </>
  );
}
