import { Eye } from "lucide-react";
import {
  type ReactNode,
  useEffect,
  useId,
  useMemo,
  useRef,
  useState,
} from "react";
import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/shadcn/ui/accordion";
import { Badge } from "@/components/shadcn/ui/badge";
import { Button } from "@/components/shadcn/ui/button";
import { Checkbox } from "@/components/shadcn/ui/checkbox";
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from "@/components/shadcn/ui/dialog";
import { FieldSet } from "@/components/shadcn/ui/field";
import { Label } from "@/components/shadcn/ui/label";
import { RadioGroup, RadioGroupItem } from "@/components/shadcn/ui/radio-group";
import { Spinner } from "@/components/shadcn/ui/spinner";
import { fieldDescribedBy, XField } from "@/components/x/components/x-field";
import { FileType } from "@/components/x/components/x-file-uploader";
import { XFormAutosave } from "@/components/x/form/components/x-form-autosave";
import { XFormDatePicker } from "@/components/x/form/components/x-form-date-picker";
import { XFormDateTimePicker } from "@/components/x/form/components/x-form-date-time-picker";
import { XFormDraftNotice } from "@/components/x/form/components/x-form-draft-notice";
import { XFormDropdown } from "@/components/x/form/components/x-form-dropdown";
import { XFormEditor } from "@/components/x/form/components/x-form-editor";
import { XFormFileInput } from "@/components/x/form/components/x-form-file-input";
import { XFormInput } from "@/components/x/form/components/x-form-input";
import { XFormRepeater } from "@/components/x/form/components/x-form-repeater";
import { XFormSwitch } from "@/components/x/form/components/x-form-switch";
import { XFormTags } from "@/components/x/form/components/x-form-tags";
import { XFormTextArea } from "@/components/x/form/components/x-form-text-area";
import { useXField } from "@/components/x/form/use-x-field";
import { useXForm, useXFormSubmit } from "@/components/x/form/use-x-form";
import { XForm } from "@/components/x/form/x-form";
import { XFormSection } from "@/components/x/form/x-form-section";
import {
  store as campaignsStore,
  customers as customersSearch,
  users as usersSearch,
} from "@/generated/routes/admin/notifications";
import { formatDateTime } from "@/lib/datetime";
import { useT } from "@/lib/i18n";
import { AudiencePreview, type PreviewResponse } from "./audience-preview";
import { CampaignPreview, type PreviewValues } from "./campaign-preview";

type Option = { label: string; value: string };

type CategoryOption = Option & {
  channels: string[];
  optOutable: boolean;
  topicable: boolean;
};

export type ComposerOptions = {
  appVersions: string[];
  audiences: Option[];
  categories: CategoryOption[];
  channels: Option[];
  locales: Option[];
  platforms: Option[];
  roles: Option[];
};

/** Customers are a separate population from staff: they alone can be texted. */
export const CUSTOMER_AUDIENCES = ["customers", "customer_list"];

/** Topic sends go to a Firebase subscriber list, so there are no people to write in-app entries for. */
export const TOPIC_AUDIENCES = ["topic", "customer_topic"];

/**
 * The channels an audience can use (a topic has no list of people to write
 * in-app entries for, and only customers can be texted) and a category is sent
 * on (Service has no email).
 */
export function offeredChannels(
  audience: string,
  options: Pick<ComposerOptions, "categories" | "channels">,
  category?: string
): Option[] {
  const allowed = options.categories.find(
    (option) => option.value === category
  )?.channels;

  return options.channels.filter(
    (option) =>
      (!TOPIC_AUDIENCES.includes(audience) || option.value !== "database") &&
      (audience !== "customer_topic" || option.value === "fcm") &&
      (option.value !== "sms" || CUSTOMER_AUDIENCES.includes(audience)) &&
      (allowed === undefined || allowed.includes(option.value))
  );
}

/** Broadcast to every customer, by list or by topic: Security and Account skip consent, so only a named list gets them. */
const BROADCAST_CUSTOMER_EXCLUDED = ["security", "account"];
const BROADCAST_CUSTOMER_AUDIENCES = ["customers", "customer_topic"];

/**
 * Security and Service are delivered per person, so they are never sent to a
 * topic; Security and Account are never broadcast to every customer.
 */
export function offeredCategories(
  audience: string,
  options: Pick<ComposerOptions, "categories">
): CategoryOption[] {
  const categories = TOPIC_AUDIENCES.includes(audience)
    ? options.categories.filter((option) => option.topicable)
    : options.categories;

  return BROADCAST_CUSTOMER_AUDIENCES.includes(audience)
    ? categories.filter(
        (option) => !BROADCAST_CUSTOMER_EXCLUDED.includes(option.value)
      )
    : categories;
}

/** A new campaign starts on push and in-app. */
export const DEFAULT_CHANNELS = ["fcm", "database"];

/** Targeting modes tucked behind "More options"; the filters audience is the one up front. */
export const ADVANCED_AUDIENCES = [
  "users",
  "devices",
  "topic",
  "customer_list",
  "customer_topic",
];

const BASIC_AUDIENCES = ["filters", "customers"];

/** The locale the page was rendered in, which `<html lang>` carries. */
const pageLocale = () =>
  typeof document === "undefined"
    ? "en"
    : document.documentElement.lang || "en";

/** Reach in the locale's plural form, falling back to `other` when a form is not translated. */
function reachText(
  count: number,
  t: ReturnType<typeof useT>,
  locale: string
): string {
  const form = new Intl.PluralRules(locale).select(count);
  const key = `ui.campaigns.summary_reach.${form}`;
  const text = t(key, { count });

  return text === key ? t("ui.campaigns.summary_reach.other", { count }) : text;
}

/** One line under the form restating what Send will do, from what the form already knows. */
export function campaignSummary(
  {
    categoryLabel,
    channelLabels,
    reach,
    schedule,
    scheduledAt,
  }: {
    categoryLabel: string | null;
    channelLabels: string[];
    reach: number | null;
    schedule: boolean;
    scheduledAt: string | null;
  },
  t: ReturnType<typeof useT>,
  locale: string
): string {
  let when = t("ui.campaigns.summary_now");

  if (schedule) {
    when = scheduledAt
      ? formatDateTime(scheduledAt)
      : t("ui.campaigns.summary_scheduled");
  }

  return [
    reach === null ? null : reachText(reach, t, locale),
    new Intl.ListFormat(locale, { style: "long", type: "conjunction" }).format(
      channelLabels
    ),
    categoryLabel,
    when,
  ]
    .filter((part) => part)
    .join(` ${t("ui.campaigns.summary_separator")} `);
}

export type CampaignDraft = {
  payload: Record<string, unknown>;
  saved_at: string;
};

type CampaignFormValues = {
  title: string;
  body: string;
  channels: string[];
  category: string;
  content: Record<string, Record<string, unknown>>;
  audience: string;
  filters: Record<string, unknown>;
  schedule: boolean;
  scheduled_at: string | null;
};

const STATUS_OPTIONS: Option[] = [
  { label: "Active", value: "1" },
  { label: "Inactive", value: "0" },
];

/** The channel's translated name, falling back to the server label when a key is missing. */
export function channelName(
  channel: string,
  options: Pick<ComposerOptions, "channels">,
  t: ReturnType<typeof useT>
): string {
  const key = `ui.campaigns.channel_names.${channel}`;
  const text = t(key);

  return text === key
    ? (options.channels.find((option) => option.value === channel)?.label ??
        channel)
    : text;
}

/** The category's translated name, falling back to the server label when a key is missing. */
export function categoryName(
  category: string,
  options: Pick<ComposerOptions, "categories">,
  t: ReturnType<typeof useT>
): string | null {
  const key = `ui.campaigns.category_names.${category}`;
  const text = t(key);

  return text === key
    ? (options.categories.find((option) => option.value === category)?.label ??
        null)
    : text;
}

/**
 * Replaces the form's own Submit with a preview step.
 *
 * A campaign cannot be recalled — once push has reached a device or an email
 * has left the transport, the only remedy is a second message apologising for
 * the first — so the last action before sending shows exactly what each channel
 * will render.
 */
function PreviewAndSend({
  options,
  preview,
  submitLabel,
}: {
  options: ComposerOptions;
  preview: PreviewResponse | null;
  submitLabel: string;
}) {
  const t = useT();
  const form = useXForm();
  const submit = useXFormSubmit();
  const [open, setOpen] = useState(false);
  const { value: channels } = useXField<string[]>("channels");
  const { value: category } = useXField<string>("category");
  const { value: schedule } = useXField<boolean>("schedule");
  const { value: scheduledAt } = useXField<string | null>("scheduled_at");
  const { value: title } = useXField<string>("title");
  const { value: body } = useXField<string>("body");
  const { value: content } =
    useXField<Record<string, Record<string, unknown>>>("content");

  const values: PreviewValues = {
    body: body ?? "",
    content: content ?? {},
    title: title ?? "",
  };
  const summary = campaignSummary(
    {
      categoryLabel: categoryName(category, options, t),
      channelLabels: (channels ?? []).map((channel) =>
        channelName(channel, options, t)
      ),
      reach:
        preview?.countable && typeof preview.users === "number"
          ? preview.users
          : null,
      schedule: schedule ?? false,
      scheduledAt: scheduledAt ?? null,
    },
    t,
    pageLocale()
  );

  return (
    <div className="flex w-full flex-wrap items-center justify-end gap-2">
      <p className="text-muted-foreground w-full text-end text-sm">{summary}</p>

      <XFormAutosave
        exclude={["image", "attachments"]}
        formKey="notifications.create"
      />

      <Button
        disabled={form.processing || !form.isDirty}
        onClick={() => form.resetAndClearErrors()}
        type="button"
        variant="outline"
      >
        {t("ui.campaigns.reset")}
      </Button>

      <Dialog onOpenChange={setOpen} open={open}>
        <DialogTrigger
          render={<Button disabled={form.processing} type="button" />}
        >
          {form.processing ? <Spinner /> : <Eye className="h-4 w-4" />}
          {form.processing
            ? t("ui.campaigns.sending")
            : t("ui.campaigns.preview_and_send")}
        </DialogTrigger>

        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>{t("ui.campaigns.send_title")}</DialogTitle>
            <DialogDescription>
              {t("ui.campaigns.send_description")}
            </DialogDescription>
          </DialogHeader>

          <p className="text-muted-foreground text-sm">{summary}</p>

          <CampaignPreview channels={channels ?? []} values={values} />

          <DialogFooter>
            <Button
              onClick={() => setOpen(false)}
              type="button"
              variant="outline"
            >
              {t("ui.campaigns.keep_editing")}
            </Button>
            <Button
              disabled={form.processing}
              onClick={() => {
                setOpen(false);
                submit();
              }}
              type="button"
            >
              {submitLabel}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}

/**
 * The override keys each channel understands, mirroring `CampaignChannelEnum`
 * on the server. Only used to decide whether a collapsed section has anything
 * in it — the server is the authority on what is stored.
 */
const FCM_KEYS = ["title", "body", "image", "action_url", "sound", "data"];
const MAIL_KEYS = ["subject", "title", "html", "attachments"];
const DATABASE_KEYS = ["title", "body", "link"];
const SMS_KEYS = ["body"];
const FCM_ADVANCED_KEYS = ["image", "sound", "data"];

/**
 * Values that mean "nothing was changed here". Without this, push would read as
 * customised from the first render, because its sound switch has to start on.
 */
const CHANNEL_DEFAULTS: Record<string, Record<string, unknown>> = {
  fcm: { sound: true },
};

/** A field path inside one channel's override payload. */
const channelField = (channel: string, key: string) =>
  `content.${channel}.${key}`;

/**
 * Whether an operator has actually written anything into this channel's
 * section, so a closed accordion can still say whether it differs.
 */
function useHasOverrides(channel: string, keys: string[]): boolean {
  const { value: content } =
    useXField<Record<string, Record<string, unknown>>>("content");
  const values = content?.[channel] ?? {};

  return keys.some((key) => {
    const value = values[key];

    if (Array.isArray(value)) {
      return value.length > 0;
    }

    if (value === undefined || value === null || value === "") {
      return false;
    }

    // `false` counts as a change when the default is `true` — turning the sound
    // off is a real override, and leaving it on is not.
    return value !== CHANNEL_DEFAULTS[channel]?.[key];
  });
}

/**
 * One channel's section of the composer.
 *
 * Collapsed by default and inheriting the shared message, because the common
 * case is one message sent everywhere — an operator should not have to retype
 * it per channel, or even look at fields they do not need. Opening a section is
 * the deliberate act of making that channel differ.
 */
function ChannelAccordion({
  channel,
  description,
  keys,
  title,
  children,
}: {
  channel: string;
  description: string;
  keys: string[];
  title: string;
  children: ReactNode;
}) {
  const overridden = useHasOverrides(channel, keys);

  return (
    <AccordionItem className="rounded-lg border px-4" value={channel}>
      <AccordionTrigger>
        <div className="flex flex-1 items-center justify-between gap-3 pe-2">
          <div className="text-start">
            <p className="text-sm font-medium">{title}</p>
            <p className="text-muted-foreground text-sm">{description}</p>
          </div>

          <Badge variant={overridden ? "default" : "outline"}>
            {overridden ? "Customised" : "Using shared message"}
          </Badge>
        </div>
      </AccordionTrigger>

      <AccordionContent>
        <div className="grid gap-4 pb-2 md:grid-cols-2">{children}</div>
      </AccordionContent>
    </AccordionItem>
  );
}

/**
 * Image, sound and custom data for push, tucked away because most campaigns
 * never touch them. Opens whenever one holds a value, including a draft
 * restored after mount, so the form never hides what it will send.
 */
export function PushAdvanced() {
  const t = useT();
  const hasValue = useHasOverrides("fcm", FCM_ADVANCED_KEYS);
  const [open, setOpen] = useState(hasValue);

  useEffect(() => {
    if (hasValue) {
      setOpen(true);
    }
  }, [hasValue]);

  return (
    <Accordion
      className="col-span-full"
      onValueChange={(next) => setOpen(next.includes("advanced"))}
      value={open ? ["advanced"] : []}
    >
      <AccordionItem className="rounded-lg border px-4" value="advanced">
        <AccordionTrigger>{t("ui.campaigns.advanced")}</AccordionTrigger>
        <AccordionContent>
          <div className="grid gap-4 pb-2 md:grid-cols-2">
            <XFormFileInput
              fileType={[FileType.IMAGE]}
              label="Image"
              maxFiles={1}
              name={channelField("fcm", "image")}
              uploadType="image"
            />
            <XFormSwitch
              description="Alerts the device with the system notification sound. Browsers do not support custom sounds, and the device's own settings still apply."
              label="Play a sound"
              name={channelField("fcm", "sound")}
            />
            <XFormRepeater
              addButtonText="Add data field"
              label="Custom data"
              name={channelField("fcm", "data")}
              wrapperClassName="col-span-full"
            >
              {(index) => (
                <>
                  <XFormInput
                    label="Key"
                    name={channelField("fcm", `data.${index}.key`)}
                    placeholder="order_id"
                  />
                  <XFormInput
                    label="Value"
                    name={channelField("fcm", `data.${index}.value`)}
                    placeholder="12345"
                  />
                </>
              )}
            </XFormRepeater>
          </div>
        </AccordionContent>
      </AccordionItem>
    </Accordion>
  );
}

/**
 * The per-channel sections. Reading the live `channels` value here re-renders
 * only this block, not the whole form.
 *
 * Every selected channel's fields stay mounted while its section is open; the
 * server prunes content for channels that end up deselected.
 */
function ChannelFields() {
  const { value: channels } = useXField<string[]>("channels");
  const selected = channels ?? [];

  if (selected.length === 0) {
    return null;
  }

  return (
    <div className="col-span-full space-y-3">
      <div>
        <p className="text-sm font-medium">Per-channel content</p>
        <p className="text-muted-foreground text-sm">
          Each channel sends the message above unless you open its section and
          change something.
        </p>
      </div>

      <Accordion className="space-y-3 border-0">
        {selected.includes("fcm") && (
          <ChannelAccordion
            channel="fcm"
            description="Title, body, image, link and sound"
            keys={FCM_KEYS}
            title="Push notification"
          >
            <XFormInput
              label="Title"
              name={channelField("fcm", "title")}
              placeholder="Leave empty to use the campaign title"
            />
            <XFormInput
              label="Link"
              name={channelField("fcm", "action_url")}
              placeholder="Leave empty to use the campaign link"
            />
            <XFormTextArea
              label="Message"
              maxLength={240}
              name={channelField("fcm", "body")}
              placeholder="Leave empty to use the campaign message"
              showCharCount
              wrapperClassName="col-span-full"
            />
            <PushAdvanced />
          </ChannelAccordion>
        )}

        {selected.includes("mail") && (
          <ChannelAccordion
            channel="mail"
            description="Subject, rich body and attachments"
            keys={MAIL_KEYS}
            title="Email"
          >
            <XFormInput
              description="Shown in the inbox. Falls back to the campaign title."
              label="Subject"
              name={channelField("mail", "subject")}
              placeholder="Scheduled maintenance tonight"
            />
            <XFormInput
              label="Heading"
              name={channelField("mail", "title")}
              placeholder="Leave empty to use the campaign title"
            />
            <XFormEditor
              description="Rich content for email only, with its own images and links. Left empty, the campaign message is sent as plain text."
              label="Body"
              name={channelField("mail", "html")}
              wrapperClassName="col-span-full"
            />
            <XFormFileInput
              description="Up to 5 files, 10 MB each."
              fileType={[FileType.PDF, FileType.IMAGE]}
              label="Attachments"
              maxFiles={5}
              name={channelField("mail", "attachments")}
              uploadType="attachment"
              wrapperClassName="col-span-full"
            />
          </ChannelAccordion>
        )}

        {selected.includes("database") && (
          <ChannelAccordion
            channel="database"
            description="Title, body and link shown in the notification bell"
            keys={DATABASE_KEYS}
            title="In-app"
          >
            <XFormInput
              label="Title"
              name={channelField("database", "title")}
              placeholder="Leave empty to use the campaign title"
            />
            <XFormInput
              label="Link"
              name={channelField("database", "link")}
              placeholder="Leave empty to use the campaign link"
            />
            <XFormTextArea
              label="Message"
              name={channelField("database", "body")}
              placeholder="Leave empty to use the campaign message"
              wrapperClassName="col-span-full"
            />
          </ChannelAccordion>
        )}
        {selected.includes("sms") && (
          <ChannelAccordion
            channel="sms"
            description="The text message"
            keys={SMS_KEYS}
            title="SMS"
          >
            <XFormTextArea
              label="Message"
              name={channelField("sms", "body")}
              placeholder="Leave empty to use the campaign message"
              showCharCount
              wrapperClassName="col-span-full"
            />
          </ChannelAccordion>
        )}
      </Accordion>
    </div>
  );
}

/**
 * The targeting section for the selected audience mode. Split out so reading the
 * live `audience` value re-renders only this block, not the whole form.
 */
function AudienceFields({
  onResult,
  options,
}: {
  onResult: (result: PreviewResponse | null) => void;
  options: ComposerOptions;
}) {
  const { value: audience } = useXField<string>("audience");
  const { value: filters } = useXField<Record<string, unknown>>("filters");
  const { value: channels } = useXField<string[]>("channels");
  const { value: category } = useXField<string>("category");
  const { value: body } = useXField<string>("body");
  const { value: schedule } = useXField<boolean>("schedule");
  const { value: scheduledAt } = useXField<string | null>("scheduled_at");
  const { value: content } =
    useXField<Record<string, Record<string, unknown>>>("content");
  const t = useT();

  return (
    <>
      {audience === "filters" && (
        <>
          <XFormDropdown
            description="Leave empty to reach every role."
            label="Roles"
            multiple
            name="filters.roles"
            options={options.roles}
            placeholder="Any role"
          />
          <XFormDropdown
            label="Account status"
            multiple
            name="filters.user_status"
            options={STATUS_OPTIONS}
            placeholder="Any status"
          />
          <XFormInput
            description="Matches against name and email."
            label="Search"
            name="filters.search"
            placeholder="e.g. acme"
          />
          <XFormDatePicker
            label="Registered after"
            name="filters.registered_from"
            placeholder="Any time"
          />
          <XFormDatePicker
            label="Registered before"
            name="filters.registered_to"
            placeholder="Any time"
          />
          <XFormDropdown
            label="Platforms"
            multiple
            name="filters.platforms"
            options={options.platforms}
            placeholder="Any platform"
          />
          <XFormTags
            label="App versions"
            name="filters.app_versions"
            options={options.appVersions}
            placeholder="Any version"
          />
          <XFormDatePicker
            description="Only devices used since this date."
            label="Active since"
            name="filters.active_since"
            placeholder="Any time"
          />
        </>
      )}

      {audience === "users" && (
        <XFormDropdown
          description="Only these people will be notified."
          label="Recipients"
          multiple
          name="filters.user_uuids"
          placeholder="Search users…"
          required
          transform={(rows: { uuid: string; name: string; email: string }[]) =>
            rows.map((row) => ({
              label: `${row.name} (${row.email})`,
              value: row.uuid,
            }))
          }
          url={usersSearch.url()}
          wrapperClassName="col-span-full"
        />
      )}

      {audience === "devices" && (
        <>
          <XFormDropdown
            description="Narrows push only — email reaches the whole audience."
            label="Platforms"
            multiple
            name="filters.platforms"
            options={options.platforms}
            placeholder="Any platform"
          />
          <XFormTags
            label="App versions"
            name="filters.app_versions"
            options={options.appVersions}
            placeholder="Any version"
          />
          <XFormDatePicker
            label="Active since"
            name="filters.active_since"
            placeholder="Any time"
          />
        </>
      )}

      {audience === "customers" && (
        <>
          <XFormDropdown
            description={t("ui.campaigns.customers_locales_help")}
            label={t("ui.campaigns.customers_locales")}
            multiple
            name="filters.locales"
            options={options.locales}
            placeholder={t("ui.campaigns.customers_any_locale")}
          />
          <XFormDropdown
            description={t("ui.campaigns.customers_platforms_help")}
            label="Platforms"
            multiple
            name="filters.platforms"
            options={options.platforms}
            placeholder="Any platform"
          />
        </>
      )}

      {audience === "customer_list" && (
        <XFormDropdown
          description={t("ui.campaigns.customer_list_help")}
          label={t("ui.campaigns.customer_list")}
          multiple
          name="filters.customer_uuids"
          placeholder={t("ui.campaigns.customer_list_search")}
          required
          transform={(rows: { uuid: string; name: string; email: string }[]) =>
            rows.map((row) => ({
              label: `${row.name} (${row.email})`,
              value: row.uuid,
            }))
          }
          url={customersSearch.url()}
          wrapperClassName="col-span-full"
        />
      )}

      {audience === "topic" && (
        <div className="bg-muted/40 col-span-full rounded-lg border p-4 text-sm">
          <p className="font-medium">
            Sent to everyone subscribed to this category
          </p>
          <p className="text-muted-foreground mt-1">
            Firebase fans the message out itself, so it delivers fast but
            reports no per-device counts. The topic follows the category you
            choose below, which is what keeps a topic send inside people's
            opt-out choices. Security cannot be sent this way, since nobody can
            leave it.
          </p>
        </div>
      )}

      {audience === "customer_topic" && (
        <div className="bg-muted/40 col-span-full rounded-lg border p-4 text-sm">
          <p className="font-medium">
            {t("ui.campaigns.customer_topic_note_title")}
          </p>
          <p className="text-muted-foreground mt-1">
            {t("ui.campaigns.customer_topic_note")}
          </p>
        </div>
      )}

      <AudiencePreview
        audience={audience}
        body={body ?? ""}
        category={category}
        channels={channels ?? []}
        filters={filters ?? {}}
        onResult={onResult}
        options={{
          channels: options.channels.map((option) => ({
            ...option,
            label: channelName(option.value, options, t),
          })),
        }}
        scheduledAt={schedule ? (scheduledAt ?? null) : null}
        smsBody={String(content?.sms?.body ?? "")}
      />
    </>
  );
}

/** The translation, or undefined when the key is missing, so a card never shows a raw key. */
function translated(t: ReturnType<typeof useT>, key: string) {
  const text = t(key);

  return text === key ? undefined : text;
}

const CHOICE_CARD =
  "flex cursor-pointer items-start gap-3 rounded-lg border p-4 text-start has-data-checked:border-primary has-data-checked:bg-primary/5 has-focus-visible:ring-3 has-focus-visible:ring-ring/50";

function ChoiceCard({
  description,
  label,
  value,
}: {
  description?: string;
  label: string;
  value: string;
}) {
  return (
    // biome-ignore lint/a11y/noLabelWithoutControl: the radio is nested inside this label
    <Label className={CHOICE_CARD}>
      <RadioGroupItem className="mt-0.5" value={value} />
      <span className="grid gap-0.5 leading-snug">
        <span className="text-sm font-medium">{label}</span>
        {description && (
          <span className="text-muted-foreground text-xs font-normal">
            {description}
          </span>
        )}
      </span>
    </Label>
  );
}

/** Radio cards bound to one form field; the cards stack on a phone. */
function ChoiceGroup({
  children,
  className,
  label,
  name,
}: {
  children: ReactNode;
  className: string;
  label: string;
  name: string;
}) {
  const { error, processing, setValueAndValidate, value } =
    useXField<string>(name);

  return (
    <XField
      className="col-span-full"
      error={error}
      htmlFor={name}
      label={label}
      required
    >
      <RadioGroup
        aria-describedby={fieldDescribedBy({ error, id: name })}
        aria-invalid={Boolean(error)}
        aria-label={label}
        aria-required
        className={className}
        disabled={processing}
        id={name}
        onValueChange={(next) => setValueAndValidate(next as string)}
        value={value}
      >
        {children}
      </RadioGroup>
    </XField>
  );
}

/**
 * The filters audience up front; the other targeting modes sit behind "More
 * options", which starts open when one of them is already chosen.
 */
export function AudienceCards({ options }: { options: ComposerOptions }) {
  const t = useT();
  const { value: audience } = useXField<string>("audience");
  const [expanded, setExpanded] = useState(false);
  const advancedChosen = ADVANCED_AUDIENCES.includes(audience);
  const shown =
    expanded || advancedChosen
      ? [...BASIC_AUDIENCES, ...ADVANCED_AUDIENCES]
      : BASIC_AUDIENCES;

  return (
    <div className="col-span-full space-y-3">
      <ChoiceGroup
        className="grid gap-3 md:grid-cols-2"
        label={t("ui.campaigns.audience")}
        name="audience"
      >
        {options.audiences
          .filter((option) => shown.includes(option.value))
          .map((option) => (
            <ChoiceCard
              description={translated(
                t,
                `ui.campaigns.audience_cards.${option.value}.description`
              )}
              key={option.value}
              label={t(`ui.campaigns.audience_cards.${option.value}.label`)}
              value={option.value}
            />
          ))}
      </ChoiceGroup>

      {!advancedChosen && (
        <Button
          aria-expanded={expanded}
          onClick={() => setExpanded(!expanded)}
          type="button"
          variant="link"
        >
          {expanded
            ? t("ui.campaigns.fewer_options")
            : t("ui.campaigns.more_options")}
        </Button>
      )}
    </div>
  );
}

/** The reason a channel is disabled is text under the row and the checkbox's description, so it reaches touch and screen-reader users. */
function ChannelCheckbox({
  checked,
  disabled,
  disabledReason,
  label,
  onChange,
}: {
  checked: boolean;
  disabled: boolean;
  disabledReason: string | null;
  label: string;
  onChange: (checked: boolean) => void;
}) {
  const reasonId = useId();

  return (
    <div className="grid gap-1">
      <Label className="text-sm font-normal">
        <Checkbox
          aria-describedby={disabledReason === null ? undefined : reasonId}
          checked={checked}
          disabled={disabled || disabledReason !== null}
          onCheckedChange={(next) => onChange(Boolean(next))}
        />
        {label}
      </Label>
      {disabledReason !== null && (
        <p className="text-muted-foreground ms-6 text-xs" id={reasonId}>
          {disabledReason}
        </p>
      )}
    </div>
  );
}

type InAppState = "auto" | "ticked" | "unticked";

function initialInAppState(selected: string[], audience: string): InAppState {
  if (!selected.includes("database")) {
    return "unticked";
  }

  // A saved in-app tick on Devices was the operator's: nothing adds it there on its own.
  return audience === "devices" ? "ticked" : "auto";
}

/**
 * The picks that survive an audience change: stale ones are dropped, in-app is
 * re-added or removed per its state, and an empty result falls back to push so
 * Send never sits with nothing ticked.
 */
function reconcileChannels({
  allowed,
  audience,
  audienceChanged,
  current,
  inApp,
}: {
  allowed: string[];
  audience: string;
  audienceChanged: boolean;
  current: string[];
  inApp: InAppState;
}): string[] {
  let next = current.filter((channel) => allowed.includes(channel));

  if (audienceChanged && inApp !== "unticked" && allowed.includes("database")) {
    if (audience !== "devices" && !next.includes("database")) {
      next = [...next, "database"];
    } else if (audience === "devices" && inApp === "auto") {
      next = next.filter((channel) => channel !== "database");
    }
  }

  if (next.length === 0 && current.length > 0 && allowed.includes("fcm")) {
    return ["fcm"];
  }

  return next;
}

/**
 * A channel the live audience cannot use is greyed out, with the reason shown
 * under it, and any stale pick is dropped.
 *
 * In-app is re-ticked when the audience changes to one that offers it, except
 * Devices, until the operator unticks it. On Devices an in-app tick the operator
 * did not make is dropped, because the device filters narrow push only and
 * in-app would reach the whole audience.
 */
export function ChannelPicker({ options }: { options: ComposerOptions }) {
  const t = useT();
  const { value: audience } = useXField<string>("audience");
  const { value: category } = useXField<string>("category");
  const {
    error,
    processing,
    setValue,
    setValueAndValidate,
    value: channels,
  } = useXField<string[]>("channels");
  const offeredKey = offeredChannels(audience, options, category)
    .map((option) => option.value)
    .join(",");
  const selected = channels ?? [];
  const inApp = useRef<InAppState>(initialInAppState(selected, audience));
  const previousAudience = useRef(audience);
  const previousKey = useRef(selected.join(","));
  // The last channel list this picker wrote itself; any other change to the
  // field (a restored draft, Reset) is the form's, and resets the in-app state.
  const ownKey = useRef<string | null>(null);

  useEffect(() => {
    const allowed = offeredKey.split(",");
    const current = channels ?? [];
    const key = current.join(",");
    const audienceChanged = previousAudience.current !== audience;
    const own = key === ownKey.current;
    const external = key !== previousKey.current && !own;

    if (own) {
      ownKey.current = null;
    }

    if (external) {
      inApp.current = initialInAppState(current, audience);
    }

    // A restored draft's channels are the operator's own picks, so they stand as saved.
    const next = reconcileChannels({
      allowed,
      audience,
      audienceChanged: audienceChanged && !external,
      current,
      inApp: inApp.current,
    });

    previousAudience.current = audience;
    previousKey.current = key;

    if (
      next.length !== current.length ||
      next.some((channel, index) => channel !== current[index])
    ) {
      ownKey.current = next.join(",");
      setValue(next);
    }
  }, [audience, offeredKey, channels, setValue]);

  return (
    <XField
      className="col-span-full"
      description={t("ui.campaigns.channels_help")}
      error={error}
      htmlFor="channels"
      label={t("ui.campaigns.channels")}
      required
    >
      <FieldSet
        aria-describedby={fieldDescribedBy({
          description: t("ui.campaigns.channels_help"),
          error,
          id: "channels",
        })}
        aria-label={t("ui.campaigns.channels")}
        className="grid gap-3 md:grid-cols-2"
        id="channels"
      >
        {options.channels.map((option) => (
          <ChannelCheckbox
            checked={selected.includes(option.value)}
            disabled={processing}
            disabledReason={
              offeredKey.split(",").includes(option.value)
                ? null
                : t(channelDisabledKey(audience, options, option.value))
            }
            key={option.value}
            label={channelName(option.value, options, t)}
            onChange={(checked) => {
              if (option.value === "database") {
                inApp.current = checked ? "ticked" : "unticked";
              }

              const next = checked
                ? [...selected, option.value]
                : selected.filter((item) => item !== option.value);

              ownKey.current = next.join(",");
              setValueAndValidate(next);
            }}
          />
        ))}
      </FieldSet>
    </XField>
  );
}

function channelDisabledKey(
  audience: string,
  options: Pick<ComposerOptions, "categories" | "channels">,
  channel: string
): string {
  if (
    channel === "sms" &&
    !offeredChannels(audience, options).some((o) => o.value === "sms")
  ) {
    return "ui.campaigns.channel_sms_customers_only";
  }

  return offeredChannels(audience, options).some(
    (offered) => offered.value === channel
  )
    ? "ui.campaigns.channel_category_no_channel"
    : "ui.campaigns.channel_topic_no_in_app";
}

/** Security and Service are dropped for a topic, so such a pick is corrected to Marketing. */
export function CategoryCards({ options }: { options: ComposerOptions }) {
  const t = useT();
  const { value: audience } = useXField<string>("audience");
  const { setValue, value: category } = useXField<string>("category");
  const offered = useMemo(
    () => offeredCategories(audience, options),
    [audience, options]
  );
  const offeredKey = offered.map((option) => option.value).join(",");

  useEffect(() => {
    const allowed = offeredKey.split(",");

    if (!allowed.includes(category)) {
      setValue(allowed.includes("marketing") ? "marketing" : allowed[0]);
    }
  }, [offeredKey, category, setValue]);

  return (
    <ChoiceGroup
      className="grid gap-3 md:grid-cols-3"
      label={t("ui.campaigns.category")}
      name="category"
    >
      {offered.map((option) => (
        <ChoiceCard
          description={translated(
            t,
            `ui.campaigns.category_cards.${option.value}`
          )}
          key={option.value}
          label={categoryName(option.value, options, t) ?? option.label}
          value={option.value}
        />
      ))}
    </ChoiceGroup>
  );
}

/** Shows the schedule picker only when the operator asked to schedule. */
function ScheduleFields() {
  const { value: schedule } = useXField<boolean>("schedule");

  if (!schedule) {
    return null;
  }

  return (
    <XFormDateTimePicker
      description="The campaign is queued automatically at this time."
      label="Send at"
      name="scheduled_at"
      required
    />
  );
}

export default function CampaignForm({
  draft = null,
  options,
  title,
}: {
  draft?: CampaignDraft | null;
  options: ComposerOptions;
  title: string;
}) {
  const t = useT();
  const [preview, setPreview] = useState<PreviewResponse | null>(null);
  const initialValues: CampaignFormValues = {
    audience: "filters",
    body: "",
    category: "marketing",
    channels: DEFAULT_CHANNELS,
    // Seeded so every override field is a controlled input from the first
    // render. `sound` is the one field with a meaningful default; the rest are
    // empty, which the server reads as "inherit the shared message".
    content: {
      database: { body: "", link: "", title: "" },
      fcm: {
        action_url: "",
        body: "",
        data: [],
        image: null,
        sound: true,
        title: "",
      },
      mail: { attachments: [], html: "", subject: "", title: "" },
    },
    filters: {},
    schedule: false,
    scheduled_at: null,
    title: "",
  };

  return (
    <XForm<CampaignFormValues>
      action={campaignsStore.url()}
      defaultValues={initialValues}
      footer={
        <PreviewAndSend
          options={options}
          preview={preview}
          submitLabel={t("ui.campaigns.send")}
        />
      }
      method="post"
      title={title}
      // The push data repeater collects key/value rows; blank ones are dropped
      // here so an empty row the operator added and left alone is not submitted.
      transform={(values) => ({
        ...values,
        content: {
          ...values.content,
          fcm: {
            ...values.content.fcm,
            data: (
              (values.content.fcm?.data ?? []) as { key?: string }[]
            ).filter((row) => (row.key ?? "").trim() !== ""),
          },
        },
      })}
    >
      <XFormDraftNotice
        draft={draft}
        formKey="notifications.create"
        noun="campaign"
      />

      <XFormSection
        description={t("ui.campaigns.section_who_help")}
        separated={false}
        title={t("ui.campaigns.section_who")}
      >
        <AudienceCards options={options} />
        <AudienceFields onResult={setPreview} options={options} />
      </XFormSection>

      <XFormSection
        description={t("ui.campaigns.section_what_help")}
        title={t("ui.campaigns.section_what")}
      >
        <CategoryCards options={options} />
      </XFormSection>

      <XFormSection
        description={t("ui.campaigns.section_how_help")}
        title={t("ui.campaigns.section_how")}
      >
        <ChannelPicker options={options} />

        {/* The whole shared message. Anything a channel renders differently —
            image, link, FCM data — belongs to that channel, below. */}
        <XFormInput
          label={t("ui.campaigns.title")}
          name="title"
          placeholder="Scheduled maintenance"
          required
          wrapperClassName="col-span-full"
        />
        <XFormTextArea
          label={t("ui.campaigns.message")}
          maxLength={240}
          name="body"
          placeholder="We'll be offline briefly tonight while we upgrade."
          required
          showCharCount
          wrapperClassName="col-span-full"
        />

        <ChannelFields />
      </XFormSection>

      <XFormSection
        description={t("ui.campaigns.section_when_help")}
        title={t("ui.campaigns.section_when")}
      >
        <XFormSwitch
          description="Otherwise the campaign is queued immediately."
          label="Schedule for later"
          name="schedule"
        />
        <ScheduleFields />
      </XFormSection>
    </XForm>
  );
}
