# Processing register

> **Status: template.** Fill in the Data Fiduciary details and confirm the Data Processor list matches what you actually have configured. The DPDP Act has no required format for this record. You still need it to answer a request for a summary of data (s.11), to meet the security duty (s.8(5), Rule 6), and to handle a breach (Rule 7).

Law this is written against:

- **DPDP Act 2023 and DPDP Rules 2025.** Most duties apply from 13 May 2027.
- **IT Act 2000 s.43A and the SPDI Rules 2011.** They apply until 13 May 2027.
- **CERT-In Directions of 28 April 2022.** They apply now.

## Data Fiduciary

|  |  |
| --- | --- |
| Data Fiduciary | _(legal entity name and registered address)_ |
| Contact for questions about processing (s.8(9), Rule 9) | _(name, role, email). Publish this in Settings › Privacy through `PRIVACY_CONTACT_*`_ |
| Grievance Officer (SPDI Rule 5(9)) | _(name, email. Usually the same person as above)_ |
| Data Protection Officer | _Required only if the Government notifies you as a Significant Data Fiduciary (s.10). Otherwise write "not a Significant Data Fiduciary, assessed on …"_ |
| CERT-In point of contact | _(name, email, phone. Required by the 2022 Directions)_ |

## Activity 1: Workforce account administration

|  |  |
| --- | --- |
| **Purpose** | Operating user accounts and access control for the internal administration system |
| **Data Principals** | Employees, contractors and other staff with an account |
| **Personal data** | Name, work email address, password hash, role and permission assignments, account status, timestamps |
| **Basis** | Legitimate use for employment, s.7(i). Consent is not needed |
| **Sensitive personal data (SPDI Rule 3)** | Passwords, stored as a bcrypt hash. Until 13 May 2027, SPDI Rule 5 needs the Data Principal's written consent (email or electronic acceptance) to its purpose. Get it through the employment contract or IT policy acknowledgement |
| **Data Processors** | None outside the Data Fiduciary |
| **Transfers outside India** | None for this activity |
| **Retention** | For the life of the account, then per [retention-schedule.md](retention-schedule.md). Identity erasure is a manual decision, because employment-record law may require retention (s.8(7)) |

## Activity 2: Security auditing and monitoring

|  |  |
| --- | --- |
| **Purpose** | Detecting and investigating unauthorised access, and attributing administrative actions to a person |
| **Data Principals** | Staff with an account. **Also people with no account**, when someone attempts a sign-in with an address that does not exist |
| **Personal data** | User id, action and changed values, IP address, user agent, URL, timestamp. For attempts with unknown addresses: only a keyed hash of the address, and its domain |
| **Basis** | s.7(i): safeguarding the employer from loss or liability. Rule 6(1)(c) and (e) also require access logs, kept for one year. CERT-In requires 180 days of ICT logs, stored in India |
| **Data Processors** | None outside the Data Fiduciary |
| **Retention** | 365 days for routine events and 365 days for security events. Do not go below one year (Rules 6(1)(e) and 8(3)). An erased user's rows are scrubbed in place, not deleted, and then expire on the normal schedule |
| **Note** | This is workplace monitoring. See [monitoring-disclosure.md](monitoring-disclosure.md) |

## Activity 3: Notifications

|  |  |
| --- | --- |
| **Purpose** | Delivering operational notifications to staff by email, push and in-app inbox |
| **Data Principals** | Staff with an account |
| **Personal data** | Email address, push registration token, and device metadata (model, OS, browser, locale, timezone, IP). Also message content, delivery outcome and opt-out timestamps. Delivery failure text may quote a rejected address; erasure overwrites it |
| **Basis** | s.7(i). These are operational messages, not marketing. If you ever send marketing, it needs consent (s.6) and its own entry here |
| **Data Processors** | Google (Firebase Cloud Messaging) for push delivery. The configured mail provider. Each needs a contract with security terms (Rule 6(1)(f)) |
| **Transfers outside India** | Push delivery sends data to Google outside India. s.16 allows this unless the Government restricts the destination country. Check the current notification |
| **Retention** | Devices: deleted 365 days after the account is deleted, or 60 days after the token goes stale. In-app notifications: 180 days |

## Activity 4: File uploads

|  |  |
| --- | --- |
| **Purpose** | Storing files that staff upload in the course of their work |
| **Data Principals** | Staff who upload files. Anyone shown or named in an uploaded file |
| **Personal data** | File contents, filename, uploader identity, upload time |
| **Basis** | s.7(i) |
| **Data Processors** | The configured storage disk. If it is object storage, name the provider and region, and record whether the region is in India |
| **Retention** | Staged uploads: 24 hours. Promoted files are kept as long as the record that references them. On erasure, only files _about_ the person (`privacy.personal_upload_types`) are deleted. Other files are detached from the person and kept, because they belong to a business record |

## Activity 5: Backups

|  |  |
| --- | --- |
| **Purpose** | Disaster recovery. Rule 6(1)(d) requires backups |
| **Personal data** | A complete copy of everything above: the database dump plus the application directory, so private uploads and logs are included. Access-request exports and service-account credentials are excluded |
| **Basis** | s.7(i). Rule 6(1)(d) |
| **Retention** | Up to 2 years for yearly backups |
| **Encryption** | `BACKUP_ARCHIVE_PASSWORD`. It is **empty by default, which means no encryption**. Set it. Rule 6(1)(a) names encryption |
| **Note** | Erasure does not reach into an existing backup. After you restore one, re-run `app:erase-user` for everyone erased since the backup was taken |

## Security safeguards (DPDP Rule 6, SPDI Rule 8)

- **6(1)(a) Encryption and masking.** TLS in transit. Passwords are hashed with bcrypt (cost 12). Backup archives are encrypted once `BACKUP_ARCHIVE_PASSWORD` is set. Failed sign-ins with unknown addresses are stored as keyed hashes.
- **6(1)(b) Access control.** Role- and panel-based permissions, and policies that authorise individual records. Step-up password confirmation for privileged actions. Sessions end immediately when an account is disabled. Production passwords need 12+ characters with mixed case, digits and symbols, and are checked against known breached passwords.
- **6(1)(c) Visibility of access.** The `audits` table records every change and every security event. Sign-in, password reset, password confirmation and impersonation are rate-limited.
- **6(1)(d) Continuity.** Scheduled backups, managed in Settings › Backups.
- **6(1)(e) One-year log retention.** `AUDIT_RETENTION_DAYS`, `AUDIT_RETENTION_SECURITY_DAYS` and `PRIVACY_OPERATIONAL_RETENTION_DAYS` default to 365. `privacy:check` warns when any of them is lower.
- **6(1)(f) Processor contracts.** _(List the contract or DPA for each Data Processor above.)_
- **6(1)(g) Organisational measures.** Secrets are kept in environment variables, out of version control. Uploads use a **private** disk by default and are served only through a short-lived signed URL that also checks ownership. Access-request exports are deleted after 7 days and excluded from backups. `php artisan privacy:check` checks the running configuration for these hazards.
- **SPDI Rule 8** treats ISO/IEC 27001, or an equivalent approved code, as reasonable security practice. _(Record your certification or audit here.)_

## Review

| Date     | Reviewer | Change         |
| -------- | -------- | -------------- |
| _(date)_ | _(name)_ | Initial record |
