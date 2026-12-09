# Privacy policy

{{company}} runs this ERP to carry out its people, customer, operations and finance work. This policy explains what the workspace records, why it records it, who can see it, how it is protected and how long it is kept.

**Last updated:** {{document_updated}}

## Who this policy covers

- **Staff and contractors** who hold a workspace account.
- **Job applicants and candidates** who apply through a published careers page, assessment or offer link.
- **Customers, leads and contacts** whose details are captured by staff, a public landing page, an enquiry form or a connected advertising channel.
- **Visitors and correspondents** who use a public support portal, send an email or reach a number handled by the contact centre.

The workspace runs at {{application_url}}. Each operating organization decides which records it keeps and who may see them; {{company}} operates the platform and the shared services behind it.

## Information the system records

| Category | Examples | Source |
| --- | --- | --- |
| Account and sign-in data | Name, work email, role and permissions, account status, organization, department, team, sign-in events, device and browser details, IP address, session history | Created when an administrator invites a user, then recorded automatically while the account is in use |
| Security data | Password hash, authenticator (MFA) enrolment, recovery-code use, single sign-on identity from Microsoft Entra ID, invitation and password-reset history, access reviews | The user, the identity provider and the security controls |
| Employment and HR data | Employee number, name, work email and phone, position, reporting line, employment type and dates, restricted personal data held in the encrypted HR field, employment contracts, leave and attendance, performance goals, appraisals and review notes | Authorized HR users and the employee |
| Recruitment data | Application details, CV, answers, assessment results, interview notes, offer responses, consent timestamp | The candidate through a careers, assessment or offer link |
| Customer and prospecting data | Lead and contact names, email addresses, phone numbers, company, industry, interests, interaction notes, consent and source, pipeline stage and value, quotes and contracts | Staff entry, imports, public forms, connected advertising and messaging channels |
| Service and communication data | Tickets, replies, satisfaction ratings, SMS and WhatsApp messages, call logs and, where the contact centre is enabled, recordings and transcripts, attachments | Staff and the people who contact the organization |
| Operations and finance records | Projects, tasks, approvals, purchase orders, assets and custody records, invoices, payments, supplier records | Staff working in those modules |
| Content and knowledge | Uploaded documents and images, knowledge articles, landing-page copy, social posts and their engagement metrics | Staff and the connected platforms |

The system does not ask for payment-card numbers or special-category data, and staff should not enter them unless the organization has approved a process for it. Free-text notes should hold only what the work requires.

## Why the information is used

- To sign people in, allocate permissions and keep an auditable record of who changed what.
- To run the workflows the organization depends on: approving requests, serving customers, paying suppliers and reporting on performance.
- To communicate about the records a person is party to.
- To protect the workspace: detect and investigate failed sign-ins, unusual access, abuse of public forms and security incidents.
- To meet the record-keeping, tax, employment and regulatory obligations that apply to the organization.
- With consent, where consent is the basis: candidate applications and marketing messages. Consent can be withdrawn at any time.

The workspace does not sell personal data, does not run advertising or retargeting trackers inside the signed-in screens, and does not make automated decisions about people. Ranking and matching in CRM, recruitment and reporting is rule-based and is reviewed by a person before any decision is taken. The optional knowledge assistant sends only the permitted knowledge sources it selects, plus your question, to the configured AI provider to draft an answer; it stays off unless an administrator enables it.

## Cookies, sessions and browser storage

| Name | Purpose | Lifetime |
| --- | --- | --- |
| Session cookie | Identifies the signed-in person; the session itself is stored on the server | Ends at sign-out, idle expiry or when an administrator revokes sessions |
| `XSRF-TOKEN` | Protects forms against cross-site request forgery | The session |
| Remember-me cookie, only when selected at sign-in | Lets a returning browser skip the password step; revoked when the account is suspended or its sessions are revoked | Until sign-out or revocation |
| Sidebar, dashboard and table preferences | Remembers collapsed navigation, dismissed dashboard cards and page size in the browser | Stored in the browser only, never on the server |

Cloudflare Turnstile runs on the sign-in screen and on public careers pages to block automated abuse; it loads from `challenges.cloudflare.com` and returns a pass or fail token. The workspace embeds no advertising pixels, social trackers or third-party analytics scripts in the signed-in screens or in landing pages it publishes. Connections in **Integration & API Management → Connector settings** are the reverse direction: the workspace reads a connected provider's data and never embeds that provider's tracking code.

## Who can see a record

Access follows the role granted to an account and the data scope attached to it. Role assignment, access reviews and session revocation are audited in **Administration → Identity**. A user with an *own* data scope sees the records assigned to them plus the records they create; a department, team or organization scope widens that only to the area an administrator selected. Restricted HR fields and sensitive uploaded files are encrypted at rest with the application key and are readable only by the roles the organization has approved.

## Sharing with service providers

The organization connects only the providers it needs, and each one receives only the data required for its function.

- **Microsoft** — optional single sign-on through Microsoft Entra ID, and Microsoft 365 mail, calendar and SharePoint/OneDrive calls made through Microsoft Graph when those connectors are enabled.
- **Google** — calendar synchronization when a user connects a Google account, and read-only Google Analytics 4 reporting for properties an administrator connects in **Integration & API Management**. The report is aggregate traffic per channel, and only those aggregate totals are stored in the workspace to display the analytics dashboard; the workspace sends no personal data to Analytics.
- **Meta, Google Ads, LinkedIn, Snapchat and WhatsApp Business** — lead and message data for the channels the organization advertises or serves customers on.
- **HubSpot** — contact and lead synchronization when the connector is enabled.
- **Cloudflare** — the Turnstile anti-abuse check.
- **Email and SMS providers** — delivery of invitations, password resets, notifications, campaigns and one-time codes through the configuration the organization supplies.
- **Hosting, database and backup operators** — storage and recovery of the application and its data.

Providers act under their own terms and privacy notices. Connector credentials are stored encrypted, and a connector stops receiving data as soon as it is disabled.

## How long records are kept

| Record | Retention |
| --- | --- |
| Invitation links | 48 hours and single use; resending invalidates earlier links |
| Sign-in sessions | Until sign-out, idle expiry or revocation by an administrator |
| Authentication and audit events | Kept for security review and access recertification; the application does not purge them automatically |
| Recruitment and candidate records | Kept until the organization deletes them; no automatic retention period is enforced |
| Business records — CRM, projects, procurement, assets, HR, finance | Per the organization's records-retention schedule; deletion is a deliberate action by an authorized user |
| Uploaded files and attachments | While the record they belong to exists |
| Knowledge, social and marketing content | While published or retained by the organization |

Deletion is permanent and cannot be undone from the interface. Where a legal hold, dispute or statutory retention period applies, the organization may delay deleting the affected records.

## Security

- Passwords are stored as one-way hashes; nobody, including administrators, can read them.
- Multi-factor authentication is available on every account and is required wherever the organization enforces it; recovery codes are single use.
- An administrator resetting a lost authenticator must confirm their own password and second factor, and the reset is audited.
- Access changes, revocation and suspension end existing sessions immediately, and API tokens can be revoked in the same action.
- Restricted HR fields, sensitive uploaded documents, connector credentials and authenticator secrets are encrypted with the application key.
- Public forms, portal links and sign-in attempts are rate limited, and support portal links use long random tokens.
- Privileged actions are written to the audit trail with the actor, time and target record.

If you believe an account or record has been compromised, report it to {{contact}} immediately so sessions can be revoked and the incident investigated.

## Your choices and rights

Depending on the law that applies to you, you may ask to see the personal data held about you, have it corrected or deleted, restrict or object to its use, receive a copy in a portable format, or withdraw consent you gave earlier. Staff can review their own profile, sign-in history and access in **My profile** and **My security**; other requests go to {{contact}} or to the administrator of the organization you deal with. We respond within the period the applicable law requires and may need to confirm identity before releasing data.

## Where data is processed

The workspace runs on infrastructure administered by {{company}} and its hosting provider, and each connected provider processes data in the regions described in its own documentation. Where a transfer crosses a border, the organization relies on the safeguards that provider offers and on its own agreements.

## Children

The workspace is a staff system and is not directed at children. Candidate and customer records should only be created for people aged 18 or over, or with the involvement of a parent or guardian where the work requires it.

## Changes to this policy

This policy is reviewed whenever a module, connector or retention rule changes. The current version always lives at {{application_url}}/legal/privacy with the date shown at the top, and material changes are announced through the workspace notice.

## Contact

Questions, data requests and security reports: {{contact}}. You can also raise a ticket through the support portal, or ask your organization administrator, who can reach the platform team.

