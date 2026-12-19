import { Head } from "@inertiajs/react";

import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/shadcn/ui/card";
import HeadingSmall from "@/components/shell/heading-small";
import { XPhoneText } from "@/components/x/components/x-phone-text";

type PrivacyNotice = {
  organisation: string;
  contact: {
    name: string | null;
    designation: string | null;
    email: string;
    phone: string | null;
    address: string | null;
  };
  extra_rights: [string, string][];
  grievance_days: number;
  regulator: string | null;
  url: string | null;
};

const RIGHTS = [
  [
    "A summary of your data",
    "what we hold about you and who it is shared with.",
  ],
  ["Correction", "of anything inaccurate or incomplete."],
  [
    "Erasure",
    "once we no longer need the data, unless a law requires us to keep it.",
  ],
  ["Complaint", "about how your data is handled."],
] as const;

export default function Privacy({ notice }: { notice: PrivacyNotice }) {
  const { contact } = notice;

  return (
    <>
      <Head title="Privacy" />
      <div className="space-y-6">
        <HeadingSmall
          description={`How ${notice.organisation} handles your personal data, and who to contact about it`}
          title="Privacy"
        />

        <p className="text-muted-foreground text-sm">
          We process your account details and your activity in this system to
          employ you and to keep the system secure. We do not sell your data or
          use it for advertising.
          {notice.url && (
            <>
              {" "}
              <a
                className="text-foreground font-medium underline underline-offset-4"
                href={notice.url}
                rel="noopener noreferrer"
                target="_blank"
              >
                Read the full privacy notice
              </a>
              .
            </>
          )}
        </p>

        <Card>
          <CardHeader>
            <CardTitle>{contact.designation ?? "Privacy contact"}</CardTitle>
            <CardDescription>
              Contact for requests and complaints about your personal data
            </CardDescription>
          </CardHeader>
          <CardContent className="space-y-1 text-sm">
            {contact.name && <p className="font-medium">{contact.name}</p>}
            <p>
              <a
                className="underline underline-offset-4"
                href={`mailto:${contact.email}`}
              >
                {contact.email}
              </a>
            </p>
            {contact.phone && (
              <p>
                <XPhoneText>{contact.phone}</XPhoneText>
              </p>
            )}
            {contact.address && (
              <p className="text-muted-foreground whitespace-pre-line">
                {contact.address}
              </p>
            )}
          </CardContent>
        </Card>

        <section className="space-y-2">
          <h4 className="text-sm font-medium">Your rights</h4>
          <ul className="text-muted-foreground list-disc space-y-1 ps-5 text-sm">
            {[...RIGHTS, ...notice.extra_rights].map(([title, detail]) => (
              <li key={title}>
                <span className="text-foreground font-medium">{title}</span> —{" "}
                {detail}
              </li>
            ))}
          </ul>
        </section>

        <section className="space-y-2">
          <h4 className="text-sm font-medium">How to ask</h4>
          <p className="text-muted-foreground text-sm">
            Email the contact above from your work address. We respond within{" "}
            {notice.grievance_days} days.
            {notice.regulator
              ? ` If you are not satisfied with the outcome, you can complain to ${notice.regulator}.`
              : null}
          </p>
        </section>
      </div>
    </>
  );
}
