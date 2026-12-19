# Personal data breach response

> **Status: template.** Fill in the contacts, have counsel confirm the reporting forms, and keep a printed copy somewhere that does not depend on this system being up. The deadlines start when you **become aware** of the incident, not when you finish investigating it.

## Two separate deadlines

| To | When | What | Law |
| --- | --- | --- | --- |
| **CERT-In** | Within **6 hours** of noticing the incident | Incident report form, sent to incident@cert-in.org.in. Covers the reportable incident types in Annexure I, such as unauthorised access, data breach, data leak, compromise of accounts and ransomware | CERT-In Directions, 28 April 2022 (in force now) |
| **Each affected Data Principal** | Without delay | What happened, when, the likely consequences, what you are doing about it, what they can do, and a contact person | DPDP Rule 7(1) (from 13 May 2027) |
| **Data Protection Board** | Without delay: a first description. Within **72 hours**: a detailed report | The facts, cause, extent, mitigation, findings about who caused it, remedial steps, and the notices sent to people | DPDP Rule 7(2) (from 13 May 2027) |

Report a breach even if it affects only one person. The DPDP Act has no exception for breaches that are unlikely to cause harm.

Until 13 May 2027, a failure to protect sensitive personal data can also lead to compensation claims under IT Act s.43A.

## Contacts

|  |  |
| --- | --- |
| Incident lead | _(name, phone)_ |
| CERT-In point of contact | _(name, email, phone)_ |
| Grievance Officer / privacy contact | _(as published in Settings › Privacy)_ |
| Counsel | _(name, phone)_ |
| Hosting / cloud provider | _(support channel, account id)_ |

## First hour in this codebase

1. **Keep evidence.** Do not truncate logs or restore a backup yet. Export the relevant `audits` rows first. Security events (logins, failed attempts, privilege grants, impersonation) carry the `security` tag, and each row has the IP address, user agent and URL.
2. **Contain the account.** Disable the affected user. `EnsureUserIsActive` and session eviction sign them out everywhere immediately. Revoke their API tokens (`personal_access_tokens`).
3. **Rotate secrets that may be exposed.** Rotate database and mail credentials, the Firebase service account and `BACKUP_ARCHIVE_PASSWORD`. Rotate `APP_KEY` only with care: changing it signs everyone out and makes existing encrypted values and signed URLs unreadable.
4. **Check the configuration.** Run `php artisan privacy:check`. A public upload disk, debug mode or the log mailer in production each widen what was exposed.
5. **Scope the data.** For each affected person, `php artisan app:export-user <id>` shows what the system holds about them. Use it to describe the breach accurately in the Rule 7 notice.
6. **Start the clock log** below, and send the CERT-In report within 6 hours, even if it is incomplete.

## Clock log

| Time (IST) | Event | By |
| --- | --- | --- |
| _(time)_ | Became aware | _(name)_ |
| _(time)_ | CERT-In report sent | _(name)_ |
| _(time)_ | Board: first description sent | _(name)_ |
| _(time)_ | Affected Data Principals informed | _(name)_ |
| _(time)_ | Board: detailed report sent (≤ 72 h) | _(name)_ |

CERT-In requires system clocks to be synchronised with the NIC or NPL NTP servers, so that these times match the logs.

## Afterwards

- Record the cause and the fix in `docs/project/decisions/`.
- If an erased user's data was restored from a backup during recovery, re-run `app:erase-user` for them.
- Review whether [processing-register.md](processing-register.md) and [retention-schedule.md](retention-schedule.md) still describe reality.
