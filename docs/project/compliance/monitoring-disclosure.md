# Workplace monitoring disclosure

> **Status: template.** The technical facts below are correct for this codebase. The legal conclusions depend on your organisation and sector, so have counsel review this document before you rely on it. See _Before you deploy_.

This application records what each named user does, where they do it from, and on which device. That is workplace monitoring. Tell staff about it specifically, not only in a general notice.

## What is recorded

### Every action: the `audits` table

For each create, update and delete, and for every login, logout, failed attempt, lockout, password reset, privilege grant and impersonation:

- who did it (the user id), and whom they were impersonating, if anyone
- what changed: the before and after values of the affected fields
- **their IP address**
- **their user agent**: browser and operating system
- the URL they were on
- the timestamp

Kept for 365 days. Security events are also kept for 365 days.

### Every device: the `user_devices` table

For each browser or app installation registered for push notifications:

- **IP address**
- device name, device model, operating system version, browser
- locale and timezone
- `last_used_at`, updated each time the app comes to the foreground. This works as a signal that the person is active
- `token_refreshed_at`

Kept until 365 days after the account is deleted, or until 60 days after the push token goes stale.

### Every session: the `sessions` table

IP address, user agent and last activity, for as long as the session lasts.

## Why

- **Security.** The audit trail exists so that an incident can be reconstructed: who changed a permission, whose account was used, where a sign-in came from. The basis is s.7(i) of the DPDP Act: purposes of employment and _safeguarding the employer from loss or liability_.
- **Legal duty.** DPDP Rule 6(1)(c) and (e) require logs of access to personal data, kept for one year. The CERT-In Directions (2022) require 180 days of ICT logs, stored in India, and incident reporting within 6 hours. See [breach-response.md](breach-response.md).
- **Accountability.** Privilege changes and impersonation are recorded so that every administrative action can be traced to a person.
- **Delivery.** The device registry exists to send push notifications to the right device and to stop sending to dead ones.

## Why this is proportionate

- It records **actions in this system** only. It does not record keystrokes, screen contents, location, or activity outside the application.
- It is **not used for performance management**, and must not be. If that ever changes, this document and the employee privacy notice must change with it.
- Retention is limited and enforced automatically. See [retention-schedule.md](retention-schedule.md).
- Failed logins with addresses that have no account are stored as a keyed hash. So the system does not collect identifiers of people who are not users.

## What is deliberately not recorded

- Passwords, in any form, anywhere in the trail.
- API tokens and push registration tokens. They are excluded from exports.
- Reads. The trail answers "who changed this", not "who looked at this".

## Before you deploy

This document cannot answer these questions for you:

1. **Have staff been told, specifically?** A general privacy notice is not enough for monitoring. Staff need to know that these particular categories are recorded. Give them [employee-privacy-notice.md](employee-privacy-notice.md) and get an acknowledgement.
2. **Are you a Significant Data Fiduciary?** Only an organisation the Government notifies under s.10 must appoint a DPO in India, run a periodic Data Protection Impact Assessment and have an independent audit (Rule 13). If you are one, this monitoring must be part of that assessment.
3. **Do sector rules add to this?** RBI, SEBI, IRDAI and other regulators have their own requirements for logs, access and data localisation. Check the rules that apply to you.
4. **Who can read the trail?** Access to the audit log is itself a control. It is gated by permission. Confirm that the list of people who hold that permission is the one you intended.
5. **Where are the logs stored?** CERT-In requires logs to be kept within India. Confirm your hosting, backup and log destinations.
