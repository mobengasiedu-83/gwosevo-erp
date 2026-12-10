# GWO SEVO ERP — User Guide

**Repository review:** 10 December 2026 · **Audience:** staff, supervisors, reviewers and administrators
**Application:** <https://erp.gwosevo.com>

## Find your module

Use the workspace map to find a module and the lead diagram to follow CRM intake through conversion.

![Map of the supplied top-level ERP areas grouped by how teams use them](https://erp.gwosevo.com/images/user-manual/module-map.svg)

![Lead workflow from capture through qualification and conversion](https://erp.gwosevo.com/images/user-manual/lead-flow.svg)

This guide is also available inside the ERP from the **User manual** link at the bottom of the workspace sidebar. The in-app manual renders this file and the linked module guides directly, so document updates appear there without copying content into a second source.

The sidebar shows the areas allowed by your role, active organization and the site's enabled modules. Use the links below to find procedures, permission requirements and limits. The guide numbers cross-reference the original documentation; the table follows the current sidebar order.

| Sidebar area | Start here for | Detailed references |
| --- | --- | --- |
| [Workspace](../module-one-workspace.md) | Personal dashboard, tasks and comments, approvals, calendars, notifications and profile | [Account and security](../module-two.md), [Approval workflows](../module-twenty.md) |
| [CRM & Customer Management](../module-two-crm.md) | Capture, import, assign, qualify, segment and convert leads; maintain accounts and contacts | [Lead management](../module-four.md) |
| [Marketing & Digital Analytics](../top-level-module-twelve-marketing-digital-analytics.md) | Campaigns, landing pages, affiliates, consent, analytics, SEO, ads, connector reports, attribution and executive intelligence | [Marketing and analytics reference](../module-ten.md) |
| [Social Media Management](../module-three-social-media.md) | Plan posts, track manually logged activity, assign work, approve content and capture social leads | [Lead connector setup](../module-twenty-one.md#social-lead-connector-setup) |
| [Commercial & Sales](../top-level-module-four-commercial-sales.md) | Opportunities, pipeline, targets, service catalogue, pricing, quotations, contracts, onboarding and renewals | [Sales](../module-five.md), [Contracts and onboarding](../module-six.md) |
| [Customer Experience](../top-level-module-five-customer-experience.md) | Contact centre, live agent activity, recordings, QA, support tickets, SLA, SMS and feedback | [VitalPBX](../module-seven.md), [Tickets](../module-eight.md), [SMS](../module-nine.md) |
| [Human Resources](../top-level-module-six-human-resources.md) | Employee records, recruitment, assessments, onboarding, attendance, leave, appraisals, training and self-service | [Employees](../module-eleven.md), [Recruitment](../module-twelve.md), [Appraisals](../module-thirteen.md), [Attendance and leave](../module-fourteen.md) |
| [Operations & Projects](../top-level-module-seven-operations-projects.md) | Projects, tasks, workstreams, milestones, timesheets, risks, deliverables and reports | [Project delivery](../module-fifteen.md) |
| [Procurement & Assets](../top-level-module-eight-procurement-assets.md) | Suppliers, requisitions, approvals, purchase orders, receipts, inventory, asset custody, maintenance and disposal | [Purchasing and inventory](../module-seventeen.md) |
| [Finance](../top-level-module-nine-finance.md) | Billing, payments, credit notes, expenses, budgets, revenue, receivables and reports | [Finance controls](../module-sixteen.md) |
| [Knowledge & Intelligence](../top-level-module-ten-knowledge-intelligence.md) | Knowledge spaces, articles, documents, AI Search, SharePoint sources, dashboards, reports and exports | [Knowledge Bank](../module-eighteen.md), [Reports and BI](../module-nineteen.md) |
| [Integration & API Management](../top-level-module-thirteen-integration-api-management.md) | Connector status and setup, integrations registry, API tokens and health history | [Provider and API reference](../module-twenty-one.md) |
| [Administration](../top-level-module-eleven-administration.md) | Organizations, departments, users, roles, permissions, approvals, settings, audit, backups and monitoring | [System settings](../module-one.md), [Identity](../module-two.md), [Organization structure](../module-three.md), [Automation](../module-twenty.md), [Security and continuity](../module-twenty-two.md) |

Module 12 is Marketing & Digital Analytics and Module 13 is Integration & API Management in the numbered sidebar guides. The [module catalogue and roadmap](module-roadmap.md) retains the original requirements and lists the limits of each operating area. The workflows below and the linked guides describe the checked-out application. Provider access, background delivery and deployment settings vary by site.

### Forms and consistent entry

Across the ERP, forms use consistent label and control typography, field sizing, focus indicators, validation states and action-button sizing. Labels for text, date and selection fields sit above their controls; related fields are grouped into aligned sections, and action buttons line up with the controls they apply to. Navigation links remain consistently sized and aligned as they wrap. These layouts adapt to narrow screens. Validation messages appear at the top of the page and, where provided, beside the affected field. Review the displayed values before saving, especially for actions that issue, approve, archive, convert or send a record.

Workspace pages use a light green and warm neutral background tint behind white content cards to help distinguish page sections while keeping text and forms readable.

### Reading lists, tiles and printouts

Every workspace area now shares one interface layer, so the same element looks the same whichever module you are in. Headings follow a single size scale and secondary text is never smaller than the smallest readable label, which previously varied between screens. Cards and metric tiles line up on the same grid, figures in list columns use tabular numerals so amounts and counts stack neatly, and status labels such as *Draft*, *Pending review* or *Blocked* always pair their colour with plain text so the meaning survives colour-blindness and printing.

Tables keep their action buttons compact and scroll sideways when a list is wider than the screen. Long tables are paged, so a screen never silently stops at an arbitrary row limit: page links appear below the table, each list keeps its own page position when a screen shows several tables, and the page size you choose in **Preferences** applies everywhere. On narrow screens metric tiles reduce to two columns, control groups stack, wide tables and the project Gantt chart scroll horizontally instead of squeezing their columns, and the manual's contents panel moves above the text. When you print a page — including this user manual — navigation, sidebars and the contents panel are omitted so only the document body is printed.

## Start by role

| Your work | First places to open |
| --- | --- |
| Staff member | **Workspace → My Dashboard**, then **My Tasks** and **Notifications**. Use **My Profile** and the account menu for personal settings. |
| Reviewer or supervisor | Check **My Approvals** for workflow requests, **My access reviews** for access recertification, and the source module for approvals such as quotes, leave, purchases or invoices. |
| Sales or marketing | Confirm the active organization, then work from CRM **Follow-ups**, Commercial **Pipeline** or Marketing **Campaigns**. |
| Customer service | Check **Tickets**, **SLA**, and **Contact Centre** for assigned work. |
| Staff with an HR record | Open **Human Resources → Self-Service** for permitted attendance, leave and timesheet actions. |
| Finance, procurement or project owner | Start with your module dashboard and open the queue where the record is managed. Review status, currency, dates and the approving role before committing the next action. |
| Administrator | Open **Administration → Users & access**, **Settings**, or **Backup & Monitoring**. Use **Integration & API Management** for supported connector setup. |

## Getting started and navigation

### Sign in

1. Open the application URL above. The application redirects to its dashboard or sign-in screen.
2. Enter your existing email address and password and choose **Sign in**. The password visibility button lets you check your entry.
3. If your account already has an authenticator, complete the challenge with a current authenticator code or an unused recovery code.
4. If enrollment is required, follow the setup in [My security](#my-security-authenticator-password-and-sessions).

Authenticator enrollment can be required by site policy or role. Microsoft sign-in appears when the deployment has enabled it. Staff already enrolled in authenticator verification continue to use it.

New staff normally receive an email invitation. Open that link, enter and confirm a new password, and submit the form. Invitations expire after 48 hours and can be used once. Ask an administrator to resend an expired invitation. Use **Forgot password** on the login screen to request a password-reset link; the response intentionally does not reveal whether an email address exists.

The sign-in footer links to the [privacy policy](#privacy-policy-and-terms-of-service) and [terms of service](#privacy-policy-and-terms-of-service), so anyone can read both before accepting an invitation or signing in.

### Use the workspace

- **Workspace → My Dashboard** is the personal dashboard. It opens with your greeting and your own task, approval, calendar and notification totals, followed by module panels, quick actions and recent activity. Lead totals, pipeline, follow-ups and shortcuts depend on your access and enabled modules. They are not organization-wide figures unless your scope permits it.
- The dark sidebar groups pages under Workspace, CRM & Customer Management, Marketing & Digital Analytics, Social Media Management, Commercial & Sales, Customer Experience, Human Resources, Operations & Projects, Procurement & Assets, Finance, Knowledge & Intelligence, Integration & API Management and Administration. **Marketing & Digital Analytics** holds the campaign workspace, the read-only **Website & App Analytics** dashboard, the **Reports & sync health** page for saved GA4 reports, exports, delivery schedules and sync health, the read-only **Search & SEO** screen, the read-only **Advertising** performance screen, the read-only **Connector Insights** dashboards that summarise the stored figures of every measurement connector group, the read-only **Attribution** board and the **Executive Dashboard** with its targets, alerts, AI insights and briefings. **Integration & API Management** sits directly above **Administration** and is the only place connector and API integration settings live: status, connector setup, registry, API tokens and health history each open on a separate page, with links shown according to your permissions.
- Click a group heading to expand it. Other groups collapse automatically; the current section opens on page load.
- On desktop, use the top-left menu button to switch between the full sidebar and the icon rail. The browser remembers that preference. Hover over a compact icon to see its label.
- On mobile, use the menu button to open navigation. Close it with the close button, the overlay or Escape.
- Press **Ctrl K** or **Cmd K**, or choose **Quick navigation**, then type a page name. Use arrow keys and Enter to choose a result; Escape closes the dialog.
- Colored tabs open related sections. The selected tab is highlighted. Animations follow your operating system's reduced-motion preference.
- When an active-organization selector appears, choose the organization and click **Switch** before entering records for it. Organization membership is required; switching does not grant additional access.
- Use the top-right account menu for **My security**, **Privacy policy**, **Terms of service** and **Sign out**. The same two legal links sit in the workspace footer. Sign out when leaving a shared workstation. Direct visits to `/logout` are also supported for bookmarked sign-out links and sign the user out before opening the login page.

### Save, search and confirm

Related fields and their action buttons align on wider screens and wrap as space becomes limited. Stacked forms keep space between controls, and keyboard focus is visible when you tab between fields.

Forms show validation messages when a required field or relationship is invalid. Correct the indicated fields and submit again. A success notice confirms a completed operation. Do not assume a change was saved if an error appears.

List pages offer search and pagination. Use the form's search button to apply a search. Every record list is paged: the number of rows per page comes from **Preferences** → **Page size**, and a search or filter you have applied is kept when you move between pages. A blank list can mean no records, a search with no matches, or restricted access.

Actions such as session revocation and review completion show a confirmation dialog. Read the consequence before choosing **Confirm change**. **Cancel** leaves the action unapplied.

### My Calendar and external calendars

Open **Workspace → My Calendar** to manage your personal events and view assigned task and approval deadlines. After an administrator configures the provider apps in **Integration & API Management**, connect your own Google Calendar or Outlook account from this page. Personal events sync in both directions; task and approval deadlines are published from the ERP and remain ERP-controlled. Choose **Sync now** for an immediate update, or rely on the five-minute scheduler when the site's Laravel scheduler is running. Disconnecting preserves your ERP events but does not remove existing provider-side events. See the [Workspace guide](../module-one-workspace.md#my-calendar) and [Integration & API guide](../module-twenty-one.md#google-calendar-and-outlook-sync) for setup and limits.

## Roles and access

| Person | Typical work | Access boundary |
| --- | --- | --- |
| Administrator / superadmin | Full application access, including system settings, users/roles, organization structure and all module actions | The active Administrator role is the superadmin; inactive accounts remain blocked |
| Staff member | Use permitted workspace and CRM actions; manage personal security | Role/direct permissions plus organization and record scope |
| Supervisor | Review permitted team/department records and organizational relationships | A job title or supervisor assignment alone does not grant permissions |
| Assigned reviewer | Inspect assigned access reviews and record decisions | Review assignment or Administrator role required |
| Delegate | Exercise valid delegated approval authority in a consuming workflow | Delegation does not grant wider record access or general role permissions |

Permissions answer **what you may do**. Membership scope answers **which records you may use**:

| Scope | Current CRM meaning |
| --- | --- |
| Own | Leads owned by you; unassigned leads use their creator |
| Team | Leads accessible through the selected team membership |
| Department | Leads accessible through the selected department membership |
| Organization | Leads throughout the permitted organization |

When you need access, give the administrator the action, organization and record type so they can check the corresponding permission and scope.

## Module 01 — System administration and configuration

**Who:** Administrator. **Open:** Administration → **Settings** (the **System configuration** page).

### General settings

1. Open **General**.
2. Maintain company name, contact email, phone, address, time zone and date format.
3. Save and check the success notice.

These settings control presentation and company details. They do not rename legal-entity records or change database login credentials. Dates are stored in UTC and displayed using the configured presentation time zone.

### Branding

1. Open **Branding**.
2. Upload an approved PNG, JPEG or WebP logo if replacing the supplied GWO SEVO identity.
3. Set the accent color and login message; maintain document header/footer settings where shown.
4. Save, then inspect the login screen and a reference-data printout.
5. Use the logo-removal option if returning to the default identity.

Outbound email carries the same identity: the header shows the company logo, and the closing line, footer and sender name show the company name from **General**, so an invitation, password reset, ticket update or report notice never arrives looking like framework mail. A PNG or JPEG upload replaces the logo in email as well; WebP is used on screen but not in email because Outlook does not display it, so email keeps the supplied GWO SEVO mark until a PNG or JPEG is uploaded. A mail client cannot read a server file path, so the image is fetched from the workspace URL — keep that URL reachable from outside the office network and send yourself a test message after changing the logo.


The shared interface uses GWO SEVO imagery, fonts and green/red/yellow accents. Branded PDF output currently uses the browser's Print / Save as PDF function.

### Preferences

Open **Preferences**, select a three-letter currency code, financial-year starting month and page size, then save. The page size applies to every paged record list, including the registers on module dashboards and custom report output. Currency/financial-year preferences do not create a finance ledger or convert existing amounts automatically.

### Module availability

Open **Modules** to see availability and configuration. CRM can be enabled or disabled; disabling it also blocks direct access to its lead pages. Administration, identity and organization are protected core modules. Planned modules cannot be enabled merely by toggling an entry.

### Custom lead fields

1. Open **Custom fields**.
2. Add a lead field with a permanent key, label and supported type: text, number, date or select.
3. For a select field, provide its allowed options. Mark it required only when users can supply the information.
4. Activate and save the field.
5. Open a lead form and check the new field.

Keys and types are immutable. Edit labels/options and availability through the existing record. Required fields are validated on lead saves. Deactivation retains previously stored values. Custom fields for other business record types await those modules.

### Reference data

Open **Reference data** to maintain countries, regions, industries and customer categories. Use uppercase codes with letters, numbers, underscores or hyphens. Add a country before a region that references it. Edit labels or deactivate obsolete entries instead of inventing replacement codes for the same meaning.

Example: create country code `GH`, label `Ghana`; then create a region linked to country code `GH`.

### Number sequences

1. Open **Numbering**.
2. Select the record sequence and review its current prefix, padding and next value.
3. Make an approved change and save.
4. Check the reference generated for the next new record.

Lead/customer allocation is transactional. Existing references stay unchanged, and next numbers cannot be moved backward into used values. Ticket and quotation sequences are reserved for those modules. Module 16 uses the invoice sequence for issued finance records.

### Import reference data

1. Open **Import / export** and prepare a CSV or XLSX file with a header row.
2. Use category, code and label columns; add parent_code and is_active when needed.
3. Upload the file and map your columns to the target fields.
4. Run the preview and resolve every validation error.
5. Review proposed updates as well as additions: category/code identifies an existing record.
6. Commit the approved preview once, then verify the reference list and audit entry.

Accepted categories are `country`, `region`, `industry`, and `customer_category`. Region parent codes must identify an existing country or one in the same import. Active values are `1` or `0`, defaulting to `1`.

Limits: UTF-8 comma-delimited CSV or `.xlsx`; maximum 2 MB uploaded, 1,000 data rows and 50 nonempty distinct headings. XLSX uses its first worksheet and supports values, not formulas/macros or legacy `.xls`. Expanded workbook limit is 20 MB. Invalid rows block the entire commit. Preview expires after 30 minutes and belongs to the signed-in user. Remapping requires a new preview. This tool does not import users or arbitrary ERP tables.

### Export and print

Open **Import / export**, choose the supported reference category/filter and export CSV or XLSX. Treat exported information according to company policy. Use the branded print option and your browser's **Save as PDF** to produce a PDF. Check the destination and page preview before saving or printing.

### Health and maintenance

**System health** checks database, storage, cache, queue connection and scheduler/worker heartbeats. Refresh the panel or use its queue probe. A healthy connection does not prove a background worker is continuously running. Missing/stale heartbeats should be referred to the operator.

**Maintenance** lets an administrator set an operational notice or enable maintenance mode. Staff/guests receive the maintenance message while administrators retain recovery access. After maintenance, disable it and confirm normal staff access. Operational notices are informational and do not themselves stop the application.

### Audit history

Open **Audit history** in System configuration to inspect configuration and structure changes, imports/exports and related activity. Expand before/after values where available. Audit entries cannot be edited through this interface. Identity-specific history also appears under **Audit activity**.

## Module 02 — Identity, users, roles and permissions

### Invite a user

**Who:** Administrator. **Open:** Administration → **Users & access**.

1. Choose the user-creation/invitation action.
2. Enter the person's name and email carefully.
3. Select at least one role and any approved direct permissions.
4. Add organization memberships. Choose each membership's scope and valid department/team where required.
5. Select an active organization that is included in those memberships.
6. Set the account's MFA requirement as appropriate and submit the invitation.
7. Confirm that the account is listed as invited. The recipient activates it using the email link.

Use **Organization structure** for branches, positions, managers and cost allocations after membership exists. Team/department assignments must belong to the selected organization. A team-scope membership requires a team; department scope requires a department.

Delivery failure leaves an invited account available for retry. Open that account and resend; do not create a duplicate. Resending invalidates previous invitations and returns you to the **Users** list with a confirmation notice. Do not send or store an administrator's password in a user's invitation.

### Change access or account status

Open the user and edit roles, direct permissions, memberships, active organization, name or status as permitted. Save and confirm the success message. Access changes revoke existing sessions and API tokens, so the user must sign in again.

| Status | Meaning |
| --- | --- |
| Invited | Awaiting one-time invitation acceptance |
| Active | May sign in subject to permissions and MFA |
| Suspended | Access stopped; sessions revoked |
| Inactive | Account deactivated; access stopped |

An invited account becomes active by accepting its invitation. Existing accounts cannot be returned to invitation status. Existing email/password are not editable on this management screen. Use password recovery or personal password change instead.

The last active Administrator is protected. Administrators cannot demote/deactivate themselves through this screen. Reassign management/reporting responsibilities and remove allocations before removing a membership that other records depend on. If a position conflicts with a new department, update its assignment first.

### Roles and permissions

1. Open **Roles & permissions**.
2. Create a business role or edit an eligible existing role.
3. Select only the permissions needed for the work and configure its MFA requirement.
4. Save, then assign the role through **Users & access**.

Built-in roles include Administrator, Sales, Operations, Human Resources, Finance, Support and Read Only. Built-ins are protected; unused custom roles can be deleted where allowed. Role changes invalidate affected sessions. Direct permissions supplement role permissions; review both when investigating access.

View/create/edit/archive/export/approve/assign permissions are defined for appropriate consumers. Future-module permissions are definitions, not available screens or features.

### My security: authenticator, password and sessions

**Open:** Account → **My security**, or the account menu.

**Enroll an authenticator**

1. Enter your current password and choose **Start authenticator setup**.
2. Within ten minutes, add a time-based/TOTP account in your authenticator app using your email and the displayed setup key.
3. Enter its six-digit code and choose **Confirm and enable MFA**.
4. Store the displayed recovery codes privately. They are shown once and each works once.
5. On later sign-ins, enter a current authenticator code or unused recovery code.

Never share the setup key or recovery codes. Replacing recovery codes requires current authentication and invalidates the old set. Optional MFA can be disabled only when the account's current requirements permit it; the action ends sessions. If all recovery methods are lost, contact another Administrator. Their administrative reset requires their own password and authenticator/recovery proof plus a recorded verification reason; your password is not changed.

**Change password**

Enter your current password, authenticator/recovery proof if enrolled, and the new password twice. New passwords require at least 12 characters with uppercase, lowercase, a number and a symbol. Choose **Change password and sign out**, then sign in again. Password reset/change ends existing sessions and does not remove MFA.

**Review sessions**

Inspect device, IP, sign-in method and last-seen information under **Active sessions**. Use **Revoke** for an unrecognized or obsolete session. Revoking the current session signs you out. Administrators can revoke all sessions/tokens from the user-management screen.

### Microsoft sign-in and email

Open **SSO & email** to inspect configuration status. Microsoft sign-in requires the operator to configure the provider application, exact registered callback and user identity links. When enabled, users must have explicit Entra tenant/object-ID links; matching email addresses alone do not link accounts or create users. Local MFA still applies to enrolled accounts.

SMTP is configured, but real invitation/reset delivery must be accepted with the operator. A configured status is not proof of delivery. Connection settings belong in `.env`; do not paste secrets into this guide or audit notes.

### Approval delegation

1. Open **Approval delegation**.
2. Select the delegator and delegate. A normal user delegates their own eligible authority; administrators can manage eligible principals.
3. Choose the supported approval permission, start/end time and a clear reason.
4. Save and inspect its scheduled/active/expired/revoked state.
5. Revoke the delegation when it is no longer needed.

The maximum duration is 90 days. Both parties need eligible organization membership and the principal must hold the relevant authority. Delegation never expands record visibility or general role permissions. The current screen defines CRM approval authority; it does not add a new lead-approval business step. Future workflows consume the authority service.

### Access reviews

**Administrator**

1. Open **Access reviews**, create a named review, assign an active reviewer and set a future due date.
2. Ensure the reviewer records a decision and evidence for every included user.
3. Inspect all decisions before choosing **Apply decisions and lock review**.
4. Confirm only when revocations are intended. Completion applies them and locks the review.

**Assigned reviewer**

1. Open an assigned review and inspect account status, roles, permissions and membership snapshot.
2. Choose **Retain access** or **Revoke access**, enter a reason/evidence, then **Record decision**.
3. If access has changed since the snapshot, use **Refresh access snapshot and clear decision**, inspect the new state and record a new decision.
4. Notify the administrator that all decisions are ready for completion.

A recorded decision is not a completed revocation. Completion requires all decisions, current snapshots and Administrator authority; last-administrator safeguards still apply. Completed reviews are locked. Scheduled creation of periodic reviews depends on the host scheduler.

### Identity audit

Administrators open **Audit activity** for login attempts and identity changes. Inspect timestamps, actor/user information and available change details. Passwords, MFA secrets, raw tokens and raw session identifiers are excluded from audit metadata.

## Module 03 — Organization, departments and branches

**Open:** Administration → **Organization**. Administrators maintain records. Staff can view organizations in which they have active membership.

### Recommended setup order

1. Create legal entities.
2. Create/link operating organizations and any parent organizations.
3. Grant user memberships in **Users & access**.
4. Create departments, branches, teams, positions and cost centres.
5. Assign people and managers, then verify the reporting/approval charts.

Existing operating organizations can remain usable until their actual legal details are entered. Do not invent registration numbers or recreate an existing organization merely to add those details.

### Legal entities and operating organizations

On **Organization structure**, open **Legal entities → Add legal entity**. Supply a permanent code/name, registration and tax details when known, contact/address, currency, time zone and availability. Save.

Open **Manage organizations → Add organization** to create an operating organization. Enter code/name, legal entity, optional parent, contact/address, time zone and availability. Parent and child organizations must share a legal entity. Parent relationships cannot form cycles.

Codes are permanent. Change a name by editing the existing record. Reassign dependent children before changing a parent's legal-entity relationship.

### Create a department

1. Select the organization card, such as **GWO SEVO Solutions**.
2. Open **Departments → Add department**.
3. Enter code/name, optional parent department, manager and purpose/responsibilities.
4. Leave it active and save.

The manager must be an active member of this organization. A parent must be an active department in the same organization. The application rejects circular parent relationships.

### Create a branch

Open the selected organization's **Branches → Add branch**. Enter code/name, manager, contact email/phone, office address, city and two-letter country code, such as `GH`. Save. Branches describe office or operational locations and can be assigned to people.

### Create a team and add members

1. Open **Teams → Add team** inside the organization.
2. Enter code/name, department, supervisor and responsibilities; save.
3. Open **People & chart** and choose **Edit assignment** beside a person.
4. Select the matching department and team, then save.
5. Repeat for other members and inspect the roster.

This implementation uses one primary team per person's organization membership. The supervisor must be an active organization member. A team with a department requires compatible member assignments. Team membership does not automatically change the user's role or scope.

### Create positions

Open **Positions → Add position**. Enter code/title, department, reports-to position, grade/level and job description. Save. Position-to-position reporting cannot contain a cycle. Assign a position to a person through **Edit assignment**; its department must match when one is specified.

A position relationship describes the structure. Set the person's reporting manager separately; choosing a position does not automatically appoint a person as manager.

### Create cost centres

Open **Cost centres → Add cost centre**. Enter code/name, department if applicable, parent centre, budget owner, cost/revenue/both classification, three-letter currency and optional nonnegative budget. Save.

Cost centres organize allocation metadata. Budgets do not post accounting entries, implement financial approvals or enforce finance spending controls in this module.

### Assign a person and cost split

1. Open **People & chart → Edit assignment** beside a member.
2. Select department, team, branch and position from this organization's active records.
3. Select a reporting manager and, if needed, a separate approval manager.
4. Leave allocation rows empty for no cost allocation; otherwise choose distinct active centres and percentages totaling exactly 100%.
5. Save and review the roster/chart. Saving reveals an additional blank allocation row when needed.

Example: 60% to `DELIVERY` and 40% to `HQ`, or 33.33% and 66.67%. The application rejects duplicates, foreign/inactive centres and totals such as 99.99%.

A membership with team/department access scope must keep the corresponding assignment. Change the scope in **Users & access** first if removing it. Department/team assignment changes end sessions so the record-scope change takes effect immediately; passwords remain unchanged.

### Reporting and approval lines

A reporting manager and approval manager must be active members of the same organization. A person cannot report to themselves or participate in a circular chain. An omitted approval manager uses the reporting manager. Both the reporting graph and this effective approval graph are checked for cycles.

On **People & chart**, choose **Reporting lines** or **Approval lines** and click **View**. Expand/collapse a person's node to explore their team. Nodes show active people, positions, departments and teams. The roster includes assignments and cost splits. Manager/approval relationships are organizational lines; business approval steps are delivered by their own modules.

### Edit or deactivate structure records

Open the relevant catalogue, search for a code/name and choose **Edit**. Names/details can change; codes cannot. Set availability inactive only after reassigning active members and dependent records. Records are retained rather than deleted.

If deactivation is blocked, inspect child organizations/departments/positions/centres, active teams, person assignments and allocations. Reassign or deactivate dependencies in the required order, then retry. Never bypass the screen by deleting database rows.

Structure changes are audited under **System configuration → Audit history**.

## Module 04 — CRM and lead management

The CRM and Customer Management top-level menu now brings these lead workflows together with account and contact directories, source management, saved segments, qualification queues, interactions, follow-ups and conversion. See the [Top-Level Module 2 guide](../module-two-crm.md) for the complete menu and local setup.

**Status:** Installed. Open CRM & Customer Management → **Leads**. All lead lists, reports, imports, duplicate candidates and actions use your active organization and record-access scope.

Facebook Lead Ads submissions can be imported automatically after an Administrator configures the Meta app and an authorized user connects a Page to its ERP organization. Google Ads Lead Form submissions can be imported through a configured Google webhook, and WhatsApp Business creates one CRM lead on a contact's first inbound message for each mapped number. LinkedIn Lead Sync and Snapchat Lead Ads can also create CRM leads after their provider credentials and webhook subscriptions are configured. Open **Administration → Integration & API Management → Connector settings** and select a connector card to open its setup dialog. Every Page, webhook, number, account and form connection has **Disable connection** and **Enable connection** actions: disabling keeps the saved credentials, mapping and captured leads but stops new provider activity for that connection, while **Remove** still deletes it permanently. Connectors are grouped into Lead Capture, CRM Import, Analytics & Reporting, SEO & Web Performance, Advertising, Social & Media Analytics, and Platform & API; administrators can grant role-specific view and manage permissions under **Administration → Roles and Permissions**. Shared app credentials remain super-administrator-only. The **Lead capture connectors** tab in Social Media Management opens Connector settings directly. In **Analytics & Reporting**, Google Analytics 4 properties and Google Search Console properties are separate cards: a Search Console row stores one exact property identifier, verifies read-only access for the connected Google user, and can be disabled, re-enabled or removed like any other connection. Provider setup, HTTPS requirements, and limitations are described in the [Integration & API guide](../module-twenty-one.md#disabling-a-connection-without-deleting-it) and the [Social Media Management guide](../module-three-social-media.md). None of these imports automatically grants email or SMS marketing consent. The figures returned by the read-only measurement connectors are also summarised outside this settings page, on **Marketing & Digital Analytics → Connector Insights**, and each connector dialog links to its own board.

**SEO & Web Performance** and **Advertising** add thirteen read-only measurement connectors to the same page: Bing Webmaster Tools, Semrush, Ahrefs, Moz Pro, Google PageSpeed Insights and Chrome UX Report, plus Google Ads, Meta Ads, LinkedIn Ads, TikTok Ads, Microsoft Advertising, X Ads and Snapchat Ads. Add one or more account connections per card, then choose **Check status** to read that account's figures with the saved credentials. Credentials are encrypted and never shown again after saving; **Replace credentials** keeps any field you leave blank. Disabling a connection keeps its credentials and last figures but blocks checks. These connectors do not change anything at the provider and do not yet add new dashboards — the latest figures appear on the connector card. See the [Integration & API guide](../module-twenty-one.md#seo-and-advertising-platform-connectors) for the identifier and credential each platform needs.

**Analytics & Reporting** also lists eight read-only analytics and behavioural platforms: Microsoft Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare. Each card opens its own standalone configuration dialog for that one platform, so you add one or more sites, projects or zones for that platform only, run **Check access** to read that account's figures, and rotate credentials without deleting the connection. Google Analytics 4 and Google Search Console keep their own cards in the same group. Some providers expose only part of their product over an API: Microsoft Clarity reports the last 24 hours of live insights and allows 10 export requests per project per day, Hotjar returns survey data only and now belongs to Contentsquare, so it connects existing Hotjar sites only, and heatmaps and recordings stay in those providers' own interfaces. Matomo needs the HTTPS address of your installation, and Mixpanel, Amplitude and PostHog accept a data region so EU projects are read from their EU hosts. See the [Integration & API guide](../module-twenty-one.md#analytics-and-behavioural-platform-connectors) for the exact identifier and credentials each platform needs.

**Social & Media Analytics** adds ten read-only connectors that complement Social Media Management: Facebook Page Insights, Instagram Insights, LinkedIn Company Page, YouTube Analytics, TikTok Display API, X (Twitter) Analytics, Pinterest Analytics, WhatsApp Business Insights, Telegram Bot API and Bunny.net. They report reach, engagement, message delivery and delivery-network performance, and they never publish posts, send messages, change Page settings or alter CDN configuration. Add one or more Pages, accounts, channels, bots or pull zones per platform, then run **Check access**; the latest figures appear on the card and the credentials can be rotated or the connection disabled at any time. Access depends on provider entitlements: Instagram Insights needs a professional account, LinkedIn needs a token approved for community management, YouTube needs a read-only refresh token because its access tokens expire quickly, TikTok tokens last 24 hours, X returns impressions only on a paid tier, Pinterest analytics need app approval, WhatsApp messaging analytics cover Cloud API numbers only, Telegram exposes bot and webhook health rather than analytics, and Bunny.net statistics are read per pull zone. Where the provider returns an account identifier, a check also confirms the credentials belong to the account you registered and fails instead of showing another account's figures. Open **Marketing & Digital Analytics → Connector Insights → Social & Media Analytics** to compare the stored figures across accounts, or to refresh every enabled connection you manage in that group in one step. Each board counts its totals up once when it opens and highlights the account you point at, and nothing on it is fetched until someone presses **Refresh figures**. See the [Integration & API guide](../module-twenty-one.md#social-and-media-analytics-platform-connectors) for the exact identifier and credentials each platform needs.

### Capture a lead

1. Choose **Capture lead**.
2. Enter the contact and company details, source, and optional source detail. Add custom fields when configured.
3. Save. The system creates a reference, calculates fit and engagement scores, detects possible duplicate contacts, and assigns the lead by matching rule or round-robin when an eligible owner is available.

Available sources are Manual, Website, API, Approved import, Referral, Inbound call, Event and Campaign. Source detail can identify the event, referring person or campaign. Website and API captures are provided by signed/authorized server integrations; a source label alone does not create an integration.

### Search and filter

Use the CRM leads list to search names, company, email and phone. Filter by status or source. Users with archive permission can include archived leads and restore them. Opening a lead shows its profile, score components, activities, status history, conversion links and any duplicate review flags.

### Assign and qualify

Owners can be assigned manually from the lead page. Administrators or users with **Lead assignment rules** access can create source/industry rules; lower priority numbers run first. Leads without a matching rule rotate among active CRM members in the organization.

Enter budget, decision authority, business need and timeline in **Qualification**. Marking the lead qualified records the status change. Fit score reflects profile and qualification completeness. Engagement score reflects recorded activities and completed tasks. The total uses the configured fit/engagement weights (defaults: 60/40).

### Review possible duplicates

The system flags same-organization matches on normalized phone number, case-insensitive email or exact company name. It does not merge or delete records. A user with duplicate-review permission can link a lead to an accessible canonical record, or mark it unique. Resolve duplicate flags before conversion when appropriate.

### Record activities and follow-ups

Add calls, meetings, notes and tasks to the activity timeline. Give tasks a due date/time, then mark them complete from the lead page. Set **Next follow-up** on the lead profile for a separate lead-level reminder. The scheduler sends in-app reminders every 15 minutes and escalates overdue follow-ups after the configured number of hours (default 24). Escalation goes to an authorized reporting manager, or an Administrator if no suitable manager can access the lead. The scheduler must be running for reminders and escalations to be delivered.

### Import leads

Users with import permission can upload a UTF-8 CSV (up to 4 MB and 1,000 data rows) with `first_name` and `last_name`. Optional columns are `email`, `phone`, `company_name`, `industry` and `interests`. Review the valid-row preview and any row errors before committing. Imported leads are tagged **Approved import**, automatically assigned, scored and checked for possible duplicates. A preview belongs to your session and active organization; if it expires or you switch organizations, upload it again.

### Website and API integrations

- **Website capture:** `POST /api/v1/leads/capture/{organization-code}` accepts validated JSON, signed with HMAC-SHA256 in `X-CRM-Signature`. The shared secret is `CRM_WEBSITE_CAPTURE_SECRET`. Keep the secret on a trusted server and proxy browser form submissions through that server. Send a unique `Idempotency-Key` with each submission.
- **Authenticated API capture:** `POST /api/v1/leads` uses a Sanctum token whose user has `leads.create` and an active organization. Send a unique `Idempotency-Key`; repeat submissions return the existing lead when the payload is unchanged and return conflict when the same key is reused with different data.

Website capture is disabled until the operator sets the secret in `.env` and clears the configuration cache. Both endpoints are rate limited. Keep credentials out of browser code and logs.

### Convert, disqualify and archive

Only qualified leads can be converted. Conversion creates or reuses an account, creates a contact and opportunity, links the records, and audits the result. Disqualify a lead with a reason when it should not proceed. Archive records to remove them from normal lists without deleting their history; authorized users can restore them.

### Reports

Open **Reports** for lead totals by source and status, conversion rate, ageing bands and owner productivity. Metrics and CSV export respect your record scope. CSV export requires the separate export permission.

## Module 05 — Sales pipeline and opportunities

**Status:** Installed. Open Commercial & Sales → **Opportunities** or **Pipeline**. Records, forecasts and reports are restricted to your active organization and opportunity access scope.

### Configure the sales catalog

An Administrator opens **Pipeline setup** and configures the four approved strategic service lines and seven approved integrated service packages. The supplied specifications do not include their names, so they are not fabricated or preloaded. Codes must be unique within the organization. The setup page also lets Administrators adjust stage labels, order and default probability. Move opportunities out of a stage before deactivating it.

Set up quotas under **Sales targets**. Select exactly one person or team and define the target period and revenue/pipeline amounts. Reports compare authorized won revenue and open pipeline for the target period.

### Create and manage opportunities

1. Choose **New opportunity** or open a qualified lead and use its conversion action. Lead conversion creates an opportunity in the **New** stage.
2. Enter the deal name, account/contact, owner, amount, expected close date and configured service line/package.
3. Move the opportunity through New, Contacted, Qualified, Needs Assessment, Proposal/Quotation Sent, Negotiation, Awaiting Customer Decision, Won, Lost or On Hold. Probability follows the configured stage value.
4. Add calls, meetings, notes and tasks on the opportunity page. Due tasks appear on the workspace dashboard; scheduled reminders require the Laravel scheduler.
5. Record competitor names and notes. A loss requires a reason. Won/Lost opportunities are closed and cannot be reopened through the pipeline.

Use the Kanban board and table to review the pipeline. The weighted forecast is amount multiplied by stage probability. Stage history and commercial changes are audited.

### Request commercial approval

On an opportunity, submit the discount percentage or nonstandard terms with a justification. An authorized approver reviews and records approval or rejection; requesters cannot decide their own request. A pending request blocks closing Won. Nonstandard terms or a declined discount require an approved request before Won. Each discount or special-terms request follows this approval step.

### Forecasts and reports

Open **Commercial Reports** for stage totals, weighted open value, win rate, average won-deal sales cycle and person/team target attainment. CSV export respects the same access scope. A weekly scheduler captures dated opportunity forecasts. Forecast accuracy compares the last available weighted forecast captured before a month begins with Won value recorded for that month; it will show **Collecting** until a completed month has a preceding snapshot.

### Setup and access boundaries

The Module 05 migration enables the module. The permission seeder grants opportunity view/create/update/assign/report permissions to Sales, approval/report permissions to Finance, view to Read Only, and all Module 05 permissions to Administrator. It adds these grants without removing other role permissions. Administrators manage the service catalog, stages and quotas. Review direct permissions and organization scope when access is insufficient.

The host must run Laravel's scheduler for weekly forecast snapshots and 15-minute due-action reminders. Existing lead-conversion opportunities receive references and initial stage history during migration. Quotations, contracts and client onboarding are implemented in Module 06.

## Module 06 — Quotations, contracts and client onboarding

**Status:** Installed. Open Commercial & Sales → **Quotations** or **Contracts**. Access follows your active organization and opportunity data scope. See the [Module 06 operations guide](../module-six.md).

Create a quotation from an opportunity. Add fixed, recurring, usage-based or negotiated pricing lines, then submit the draft with a justification for independent approval. Approved and rejected quotes are preserved; make changes by creating a new version. Use **Print / Save PDF** for a customer-ready quote.

Create a contract draft from an approved quote. Add its term, renewal date, SLA, deliverables and approved template, then upload the signed agreement before activating it. Maintain onboarding checklist items and private documents; explicitly mark material client-visible before generating an expiring client link. Handover requires all checklist items complete or approved, and another user must accept it.

The system sends renewal reminders for active contracts within 30 days and lets authorized users create a linked renewal opportunity. Run the host Laravel scheduler daily. The module does not calculate tax, execute electronic signatures, or supply legal contract language or pricing thresholds. Configure company-approved templates, pricing rules and role permissions before live use.

## Module 07 — Contact centre and VitalPBX

**Status:** Installed. Open Customer Experience → **Contact Centre**. Records and matching are scoped to the active organization.

The screen provides call and queue summaries, inbound/outbound/missed/abandoned call logging, customer matching by phone, disposition notes and follow-up time, agent extension mappings, agent availability, QA forms and 0–5 evaluation scoring. `calls.view` grants view access; `calls.disposition` allows call logging and disposition; `calls.configure` manages PBX profiles and mappings; `calls.qa.manage` manages QA; and `calls.recordings.view` grants access to recording references and playback. Administrator receives all permissions; Support gets view/disposition; Operations gets view/disposition/supervise. Review role assignments before use.

To commission a provider, an authorized user creates a PBX profile. The webhook signing secret is shown once in the success message; store it in the approved PBX configuration. Set the approved HTTPS API base URL, then activate the profile to accept signed inbound events at `/api/v1/pbx/{connection}/events`. Requests use `X-PBX-Timestamp` and `X-PBX-Signature`, where the signature is HMAC-SHA256 over `<timestamp>.<raw request body>` using the profile secret; timestamps must be within five minutes. Events are rate limited. The supported payloads are `call.completed` and `agent.activity`; consult the integration owner before mapping VitalPBX/Asterisk events to them.

**Provider commissioning remains required:** configure the VitalPBX HTTPS API key and tenant in `.env` and map each ERP user to their own extension. Active Administrator/superadmin accounts can dial; regular users need `calls.dial`. **Click to dial** rings the selected user's mapped extension first; after they answer, VitalPBX calls the entered destination. The API key stays on the server. The known CDR `getRecordingAuthParam()` exception is raised by VitalPBX and must be corrected by the PBX vendor/update path.

In **VitalPBX extensions**, set **Lookback (days)** next to **Sync call history** to import completed calls. **Sync extensions** is on the same row and refreshes the directory. The scheduled import runs every five minutes when the Laravel scheduler is active. The last successful sync timestamp advances only after all pages are processed. If a manual import exceeds 100 pages, enter fewer days and retry. See the [Contact Centre and VitalPBX module guide](../module-seven.md) for setup and troubleshooting.

**Customer Experience → Recordings** lists the call MSISDN and the CDR reference for each recording. To fill in references for previously imported calls, re-sync the relevant lookback period. Select **Play** beside an available VitalPBX recording to open the audio controls next to the button.

Use **Contact Centre → PBX profiles** to add, edit, or delete a profile and manage signed events. This section requires `calls.configure`. Compare profile numbers and mapping counts when two profiles have the same name. Deleting a profile removes its extension mappings and keeps previously imported calls.

**Live Monitoring** shows the last reported extension state. If a mapped extension shows **Waiting for activity**, check that signed events are enabled and that the VitalPBX relay sends activity for that profile and extension. Call history sync can succeed independently. See [Connect Live Monitoring to VitalPBX](../module-seven.md#connect-live-monitoring-to-vitalpbx).

Use **Log call** to enter the event and number details. The ERP attempts an exact phone-digit match against the active organization. Verify caller identity before linking the call to a customer. The **Call records** filters and **Filter** button share one row in Contact Centre and on the dedicated Call Records page. In Contact Centre, use **Edit disposition** on the call's row to enter an outcome, notes, or follow-up. Supervisors create a quality form using one criterion per line, then score each criterion from 0 to 5.

## Module 08 — Customer support and ticketing

**Status:** Installed. Open Customer Experience → **Tickets**. Access is scoped to the active organization and controlled by `tickets.*` permissions.

Create a ticket with requester details, category, priority, related CRM contact/account, or a call record. Assign a team and agent, update the lifecycle (open, assigned, in progress, waiting, resolved, closed), and add customer-visible replies or internal notes. Attachments are stored on the private local disk and downloaded only by authorized organization members or through the ticket's customer portal link.

Administrators or users with `tickets.manage` add categories and set response/resolution targets by priority. Targets are elapsed minutes, begin at ticket creation, and apply to new tickets. The scheduled `tickets:check-sla` command records each breach once and routes the ticket to its escalation owner. Keep the Laravel scheduler running (`schedule:run` once per minute) for breach detection. The ticket list summarizes open, unassigned, breached, reopened and average resolution hours.

Use the **customer portal submission link** `/support/submit/{organization-code}` for unauthenticated requests. The requester receives a private bearer link after submission; anyone holding that link can read public ticket messages, reply, download public attachments and submit satisfaction feedback after resolution. Treat the link like a password. Internal notes remain hidden.

Authenticated integrations can create tickets at `POST /api/v1/tickets` using a Sanctum token for an active user with `tickets.create` in the active organization. An email-to-ticket service can forward parsed mail to this endpoint with `channel=email`; this ERP provides the secure intake API, while mailbox polling/forwarding remains part of the operator's mail setup. Call-centre agents can link a ticket to an existing call record on creation.

Attachments are limited to five per message, 10 MB each, with PDF, common image, text/CSV, Word and Excel formats. The standard local disk is private; configure encrypted private storage and backups for production. SLA calculations use elapsed time rather than business calendars. Ticket creation, assignment changes, public replies, and status changes notify the requester in-app and by email. Open in-app alerts from the notification bell or **Workspace → Notifications**. In-app requester notifications go to an active user in the same organization whose email matches the requester; external portal-only requesters receive email. Assigned agents get in-app and email notifications on assignment, reassignment, or SLA escalation. Internal notes and attachments are excluded from requester notifications. Portal links are bearer credentials.

## Email activity log

Laravel email attempts and successful sends are recorded in `storage/logs/email.log`; failed mail notifications are marked as failures. Entries include recipient addresses, subject and message ID, but never message bodies or attachments. Follow the file with `tail -f storage/logs/email.log`. Ensure the production PHP user can write to `storage/logs`.

## Module 09 — SMS and communication management

**Status:** Installed locally. Open Customer Experience → **SMS**. The active Administrator/superadmin has all SMS permissions. Other roles have only their configured grants; assign sending, campaign management, consent administration and template management to the staff responsible through Administration → Roles & Permissions.

Configure the local `.env` using the TXTConnect API key and an approved sender ID:

```dotenv
TXTCONNECT_BASE_URL=https://api.txtconnect.net/dev/api
TXTCONNECT_API_KEY=your_api_key
TXTCONNECT_SENDER=your_approved_sender
TXTCONNECT_UNICODE=1
TXTCONNECT_TIMEOUT=15
```

Set `TXTCONNECT_UNICODE=1` to match the supplied working Postman request; use `0` for regular SMS. The selected string value is sent in the JSON body. Then clear cached config with `php artisan config:clear` and restart the queue worker. The integration sends individual HTTPS POST requests to TXTConnect's `/sms/send` API using a Bearer token and `to`, `from`, `unicode` and `sms` fields. Credentials remain server-side. [TXTConnect API documentation](https://txtconnect.net/ApiDocumentation)

Before sending, record each phone number's explicit opt-in and the evidence source in the **Consent register**. Opt-outs suppress subsequent sends. Transactional sends and campaigns are rejected unless every target is opted in for the active organization. Add approved templates, then queue a single message or create a campaign. Campaigns support up to 5,000 explicitly entered numbers and optional future scheduling. They do not auto-import or infer consent from CRM records.

Start a queue worker that listens on the `sms` queue, for example `php artisan queue:work --queue=sms,default`. For scheduled campaigns, also keep Laravel's scheduler running once per minute (`php artisan schedule:run`). Review the message history for queued, submitted and failed records; retry a failed send manually, up to three attempts. Since the TXTConnect documented send API does not document an idempotency key, the ERP does not blindly auto-retry ambiguous network failures. “Submitted” means the provider accepted the request; the current ERP does not yet ingest or query delivery receipts, so it does not claim that the handset received the message.

Each message history entry can link to an organization contact or support ticket. SMS bodies and recipient phone numbers are personal data; assign `sms.view` and reporting access accordingly, and follow the organization's retention and consent policy. No SMS is sent as part of the local migration or permission seeding.

## Module 10 — Marketing campaigns and lead generation

In the top-level manual, this work is grouped as **Module 12 — Marketing & Digital Analytics**. The sidebar group, the split between reporting pages and connector configuration, and the operating boundaries are documented in the [top-level Marketing & Digital Analytics guide](../top-level-module-twelve-marketing-digital-analytics.md).

**Status:** Installed locally. Open **Marketing & Digital Analytics → Marketing Dashboard**. The sidebar submenu splits the dashboard into **Marketing Dashboard** (overview), **Campaigns**, **Landing pages**, **Affiliates & referrals** and **Contact preferences**; each item opens `/marketing?section=<name>` and shows only that panel, so the page can be bookmarked or shared at the section you use. The overview shows a status donut of every campaign, planned budget compared with actual spend per channel, and the five most recent campaigns; select a section tab to reach its forms and register. The active Administrator/superadmin can view and manage campaigns, tasks, contact preferences, landing pages, affiliate records, and website analytics. Other roles need `marketing.view` plus the relevant management permissions assigned through Administration → Roles & Permissions, and anyone without the matching management permission sees which permission is required instead of a form. The same group carries the read-only **Attribution** board and the **Executive Dashboard** with targets, complete-window alerts, human-reviewed AI insights and scheduled briefings.

Users with `marketing.analytics.view` also see **Website & App Analytics**, which shows read-only Google Analytics 4 figures. Its menus are **Overview**, **Acquisition**, **Audience**, **Engagement**, **Pages & screens**, **Landing pages**, **Devices**, **Geography**, **Key events**, **Product comparison** and **Realtime**; each menu keeps its own tab in the URL. Pick a start and end date (the default is the last 28 complete days ending yesterday, and one report may cover at most 366 days) and either one property or every enabled property, with an optional platform filter (website or mobile app) and an optional default channel group filter; a channel-filtered read is stored separately from the unfiltered read, so clearing the filter shows the figures stored for it. Reading a dated menu never calls Google: the page renders what the ERP already stored for that menu and period, with its coverage dates, the capture time and a status (complete, partial, stale, empty or missing), and a user with `marketing.analytics.manage` presses **Load <menu> for <period>** to ask Google again. **Export <menu> (CSV)** downloads those stored figures exactly as the page shows them and needs `marketing.analytics.view`; realtime and product comparison are assembled differently and are not exported. **Overview** shows active users, new users, sessions, views, engaged sessions, key events, engagement rate, engagement time and average engagement time with the change against the previous period of the same length, then a daily sessions chart: the vertical axis is labelled up to a rounded maximum, the first, middle and last dates are labelled, the highest day keeps its session count above the marker, and **Show the daily numbers** opens a scrollable table of the same days with sessions and active users. Hovering or focusing the chart adds a crosshair and a read-out for the nearest day, the arrow keys step through the days once the chart has focus, and the **Sessions** and **Average** buttons in the legend switch those layers on and off. The breakdown menus (including **Audience**, which asks for country, device category, operating system and platform as four separate reports) list rows per dimension with a totals row and mark the rows Google withheld below its demographic threshold; **Product comparison** keeps one line per property and never adds properties together; **Realtime** reads Google's last 30 minutes live for one property, stores nothing and needs `marketing.analytics.realtime` or `marketing.analytics.manage`. Property IDs are mapped to product names, display names, platform and owners, each property can be set to on-demand, daily or hourly loads, and **Check this property with Google** stores which approved fields the property can answer. The ERP stores only aggregate figures and never sends ERP data to Google Analytics. Configure the GA4 connection itself in Module 21 → Connector settings. A property whose connection is disabled there is listed as disabled, excluded from the figures and from scheduled loads until it is enabled again. A link naming a property mapped to another organization is refused instead of being widened to every property.

Users with `marketing.analytics.view` also see **Reports & sync health** (`/marketing/analytics/reports`), the automation page for the same Google Analytics 4 properties. It has four parts. **Sync health** lists every mapped property with its status (current, on demand, stale, failing or reconnect needed), the last successful read, how many days of history are stored, and the newest attempt with its attempt count and provider error; it also states how many chunks are queued and how long the oldest has waited. Users with `marketing.analytics.sync.manage` queue a read from the same page: **Hourly** reads the newest complete day, **Nightly** re-reads the last seven complete days for late data, **Backfill** walks the last 90 days in seven-day chunks, and **Exact window** reads only the dates chosen. Days are complete in the property's own timezone, the schedule also runs these reads in the background, and a property whose Google account was revoked pauses instead of retrying forever. **Saved reports** store an approved definition — one dated menu, one product, one platform, one channel and one window — and re-saving the same name increments its version; saving needs `marketing.analytics.export` or `marketing.analytics.manage`. **Delivery schedules** send a saved report as CSV, Excel or PDF to up to ten colleagues daily, weekly or monthly; who may receive it is decided again when the mail is sent, so a deactivated account, a removed membership or a withdrawn analytics permission stops the delivery, and each occurrence is produced once even if the scheduler runs twice. Scheduling needs `marketing.analytics.schedule` or `marketing.analytics.manage`. **Export history** lists every queued file with its period, format, status, row count, size and expiry: files are written by a queue worker into private storage, offered only once complete, downloaded with `marketing.analytics.view` plus the export permission (or by the person who asked for it), and deleted after seven days. Exporting never spends Google quota because it is built from the figures the analytics screen already stores. Automation needs a running queue worker and the Laravel scheduler (see the Module 10 guide for the commands).

**Search & SEO** (`/marketing/search`) reads the same read-only Google Search Console properties verified on the Search Console card in Module 21 → Connector settings. Its seven menus are **Search overview**, **Queries**, **Pages**, **Devices**, **Countries**, **Sitemaps** and **URL inspection**. The overview shows clicks, impressions, average CTR and average position for a settled 28-day window with the change against the previous 28 days of the same length, a daily clicks chart with hover, keyboard and legend controls, the top ten queries and landing pages, and a per-property table. The other menus page through the stored row-level figures for each grain with a per-row change, list every submitted sitemap read-only with its last read time, errors and warnings, and inspect one URL at a time, storing the verdict, coverage, canonical and crawl time. Users with `seo.mapping.manage` load new figures with **Load latest settled 28-day figures** or refresh the sitemap list; users with `seo.inspect` queue a URL inspection. The window ends three days ago because Search Console reporting lags by about two days. Google withholds low-volume searches, so the daily rows can add up to slightly less than the provider totals and a row table can be capped, which the screen states; the headline totals are always the provider's own aggregate figures. Search clicks are not GA4 sessions. The screen never submits a sitemap, requests indexing or changes anything at Google.

**Advertising** (`/marketing/advertising`) reports the Google Ads and Meta Ads accounts saved on the Advertising cards in Module 21 → Connector settings. A user with `ads.mapping.manage` presses **Add to reporting** on a saved connection, optionally names the product and picks the attribution window (Meta offers 7-day click and 1-day view, 1-day click and 1-day view, 7-day click or 1-day view; Google Ads uses its own conversion actions and is labelled as the provider default). **Load latest settled 28-day figures** then reads the reported window and the window before it, both ending two days ago because both providers restate their latest day, and the daily `analytics:sync-ads` command keeps it current. The menus are **Overview** (spend, impressions, clicks, CTR, conversions, CPC, CPM, CPA and platform-reported ROAS with their change, plus a daily trend), **Campaigns**, **Ad groups / ad sets**, **Ads**, **Spend** and **ROAS**, and each row belongs to one grain only — a campaign total is never added to its ad groups, because that would count the same money twice. Costs stay in the account's own currency; a consolidated figure appears only when every amount could be converted with a rate Finance approved for that currency and day, and a currency with no rate leaves the total **Unavailable** while the native amount stays visible. Reading needs `ads.view`, spend and ROAS additionally need `ads.cost.view`, and loading figures or saving a rate needs `ads.mapping.manage`. Rates, CTR, CPC, CPM, CPA and ROAS read **N/A** when the denominator is zero, Google Ads and Meta Ads conversions are never added together as unique sales, and the page never creates a campaign, changes a budget or publishes an ad.

**Attribution** (`/marketing/attribution`) shows which arrival earned a deal and what Finance billed for it. Its three tabs are **Funnel** (the leads captured in the period and how many of those same leads were qualified, became opportunities and were won, with each step's rate, the aggregate GA4 session count, advertising spend at the campaign grain, won revenue net of issued credit notes, cost per lead, cost per won deal and return on investment), **Credit by model** (one model and one revenue basis at a time, with credited revenue per currency, the unknown bucket kept separately, and a row per deal naming the source, medium, campaign, content, term, position, capture time and consent of the touch that earned it) and **Finance reconciliation** (each model and basis compared with the invoices, payments and credit notes behind it, per currency, with the variance). Two versioned models are stored: **First touch** keeps the earliest permitted arrival, and **Last non-direct touch** keeps the latest arrival that still carried marketing evidence and skips a direct visit. Only arrivals from the 30 days before the lead was created may claim it, and a deal with no stored touch stays in its own **unknown** group instead of being folded into a channel. Two models are never added together. The public landing page stores only the standard UTM fields, a permitted click ID, the landing path without its query string, the referring host and the consent status asserted at submission — never a name, email or phone number — and the form submission attaches the remembered first and last arrival to the new lead even when the form's own address carries no tracking parameters. Money is Finance's own net amount: the **booked** basis is the issued invoice, the **collected** basis is a posted payment less its tax share, and an issued credit note is a negative refund. Tax is never attributed, re-reading the same invoice or payment never adds the amount twice, and a consolidated figure appears only when Finance approved a rate for every amount in scope. Figures refresh when an invoice is issued, a payment is posted or a credit note is approved, hourly in the background, and on demand with **Refresh from Finance**, which is queued rather than recomputed while the page loads. Reading needs `marketing.attribution.view`; refreshing needs `marketing.attribution.manage`. To price a deal, link it to its invoice with the optional **Deal ID** on the Finance invoice form; without that link the deal has credited revenue but no Finance amount to reconcile against.

The same permission also opens **Connector Insights**, one read-only dashboard per connector group: **Analytics & Reporting**, **SEO & Web Performance**, **Advertising** and **Social & Media Analytics**. Each board reads the small account snapshot that **Check access** stored with the connection, so it shows the figures without opening the settings dialog. The **All groups** view lists every platform with its connection count, headline figures, failing checks and last check; a single group view compares accounts on their headline figure, totals a countable metric across accounts, and lists each account's stored metrics. Money, status codes, currencies and averages stay per account because totalling them would mix currencies or add up unrelated averages. Users with the group's connector manage permission also get a **Refresh figures** action that re-runs the documented access check for every enabled connection they manage in that group; failures are recorded on the connection and shown on the board. The board never contacts a provider until you ask it to, never writes to a provider and never renders a credential.

**Executive Dashboard** (`/marketing/intelligence`) is the management board over the same stored facts. Its tabs are **Executive overview**, **Targets**, **Alerts**, **AI insights** and **Briefings**. The overview shows sessions, advertising spend, impressions, clicks, platform conversions, leads, qualified leads, opportunities, CRM won deals, open pipeline, Finance revenue, cost per lead, cost per won deal, ROI, platform ROAS and data age, each with the change against the previous complete period of the same length, its target progress and a link to the source report; below it, platform conversions are shown beside CRM won deals and are never added to them, and a coverage table separates *zero* from *nothing stored* with each source's status, rows, days and newest row. A product scope only counts a CRM record when a stored touch named that product. Money stays in its own currency and a consolidated figure appears only when Finance approved a rate for every amount in scope. **Targets** are stored per metric, product and period with a fixed unit and a direction, and every save is written to the target history, so a revised number never erases the earlier agreement; saving needs `executive.manage`, and reading needs `executive.view`. **Alerts** compare a complete window with the complete window of the same length before it and set a percentage threshold, a minimum sample and a cooldown; the rule plus the complete window is stored once, so evaluating the same window again writes one alert, and recipients are resolved again when it fires. **AI insights** send only an aggregate snapshot to the configured provider — metric ids, values, units, periods and source reports, never a person or credential — store it with the run and its hash, model and prompt version, then validate every claim: an observation must name a metric in the snapshot and repeat its value within one percent, and a hypothesis must be grounded in known metrics. A valid answer waits as **pending** for a reviewer with `insights.review`; an answer that cites an unsupported metric or value is **flagged** with its issues and can only be rejected or regenerated, and only an approved run may appear in a briefing. If the provider is off or unreachable the run is recorded as failed and the board keeps working. **Briefings** are weekly (previous Monday to Sunday) or monthly (previous calendar month) in their own timezone, delivered at `EXECUTIVE_BRIEFING_HOUR` with a signed link that re-checks `executive.view`, a delivery log per recipient and an opt-out that stops the mail without removing access. The scheduler runs `marketing:evaluate-alerts` daily at 05:50 and `marketing:deliver-briefings` every fifteen minutes. The Executive Dashboard never changes a campaign, budget, message or customer record on its own; an AI recommendation is for human review.

**Connector Reporting** (`/marketing/connectors`) is the per-account reporting home. Every access check, insight refresh or report refresh now stores its reading, so each connection gets a report page showing its latest figures, the change against the previous reading, a small trend line, and a table of stored readings with their sources and check messages. The dashboard groups the accounts by connector group, shows the headline reading and movement per account, links each account to **Website & App Analytics** or **Search & SEO** where those connectors keep their own history, and lists the lead-capture and CRM-import connectors with the leads they actually delivered into this organization (last 30 days and all time). Users with the connector group's manage permission can load a new reading from a report page. Reporting is gated by `marketing.analytics.view` plus the connector group's view permission, and lead counts additionally need `leads.view`. A reading that matches the previous one is not stored twice, so a flat trend line means the figure genuinely did not move.

Plan campaigns by objective, channel, owner, dates and budget. Optional CRM audience filters are evaluated within the signed-in user's lead access scope. Open a campaign to activate/pause/complete it, record actual spend, add tasks, and review campaign-attributed leads when you also have `leads.view`.

Users with landing-page management access can create a draft or published lead form for a campaign. The public URL appears after saving. Publish it only after the campaign is active. The form stores a new CRM lead with campaign and optional affiliate attribution, and it carries the arrival that brought the visitor: only the standard UTM values, a permitted click ID (such as `gclid` or `fbclid`), the landing path without its query string, the referring host and the consent status asserted on the form are kept, never a name, email or phone number. Email and SMS consent boxes are optional and unchecked; an SMS opt-in also updates Module 09's SMS consent register. Marketing consent records and destinations are visible only to users with `marketing.consent.manage`.

The module does not send campaign email or SMS, customize landing-page layout, calculate commissions or settle affiliate payments. Conversion counts use converted CRM leads; won revenue and ROI are attributed on **Attribution** from Finance's own invoices, payments and credit notes, never from a platform's conversion value. Use Module 09 for separately authorized, consent-checked SMS sends. Campaign actual spend is a reporting figure and does not create a finance entry. The marketing feature flags and environment values are listed in the [Module 10 guide](../module-ten.md#local-deployment); the executive AI provider is off until it is deliberately configured, and no marketing figure changes a campaign, budget or customer record automatically.

## Module 11 — Human resources and employee records

**Status:** Installed locally. Open Human Resources → **Employees**. The Human Resources role receives the Module 11 permissions when `IdentitySeeder` runs. The active Administrator/superadmin can also access all HR functions. Other roles must be assigned `hr.view` and only the management permissions they need.

The directory is scoped to an organization. Create an employee record with an employee number, employment type/status, work contact details and assignment. Link an ERP account only when the employee is an active member of that organization. Department, team, branch, position and manager are stored as HR assignments; maintain the separate Organization structure membership when you need those values to govern ERP access.

Personal and emergency details require `hr.sensitive.view` / `hr.sensitive.manage`. Contract terms and disciplinary case content use encrypted database casts and separate restricted permissions. Employee documents are encrypted with the application key and stored on Laravel's private local disk; only users with `hr.documents.view` can download them. Preserve the production `APP_KEY` and encrypted private storage backups together. A key loss makes encrypted HR details and files unreadable.

Add employment contract dates and renewal dates to see upcoming renewals. Record job changes, add onboarding/offboarding checklist tasks, maintain training courses and employee completion/certificate records, and use the reports for headcount by status, average recorded tenure and a simple 12-month turnover percentage.

Marking an employee **Terminated** does not deactivate a linked ERP login. Use Administration → **Users & access** to suspend or deactivate that account; this keeps access revocation, session termination and the protected last-administrator recovery rule in the identity workflow. Checklist creation is manual; the module does not auto-create tasks or perform payroll, attendance, leave balances, asset transactions, or HR approvals.

The application encrypts HR restricted fields and uploaded files using `APP_KEY`. Review applicable employment, privacy, retention, and access policies before production use; limit document and disciplinary-case permissions to authorized HR staff.

## Module 12 — Recruitment and assessments

**Status:** Installed locally. Open Human Resources → **Recruitment** or **Assessments**. The Human Resources role receives candidate, interview, assessment, offer-management and hiring permissions when `IdentitySeeder` runs. Requisition approval and offer approval are separate grants. Assign `recruitment.view` and `recruitment.applications.view` with `recruitment.requisitions.approve` or `recruitment.offers.approve` to the appropriate independent approvers.

Submit and approve a hiring requisition before creating a vacancy. Publish the vacancy to make its public careers page available. Applicants must agree to the recruitment use notice; candidate profile details and resumes are stored encrypted. Recruiters with `recruitment.applications.view` can review applicants and resumes; `recruitment.applications.manage` permits stage changes and screening notes.

Create interview schedules and record scores with `recruitment.interviews.manage`. Create a timed assessment template with one question or criterion per line, assign it, and share the candidate link shown after assignment. Practical and speech assessment uploads are encrypted. Assessors score submissions manually; there is no automated speech transcription, integrity monitoring or automatic score calculation.

Offer terms require an authorized approver. After approval, the generated response link is shown once for HR to share using the organization's approved communication process; the application does not email candidates. Convert only an accepted offer to an HR employee record. The new record begins in preboarding and does not create a login automatically. Use the applicant funnel and average time-to-hire report for organization-scoped summaries.

Candidate data is encrypted using `APP_KEY`. The system records consent but does not enforce a retention period or automatically purge candidate records. Set the organization's privacy, retention and assessment policies before publishing vacancies. See the [Module 12 recruitment guide](../module-twelve.md) for the detailed workflow and permissions.

## Module 13 — Performance management and appraisals

**Status:** Installed locally. Open Human Resources → **Appraisals**. The Human Resources role receives cycle viewing, self and manager review, KPI, feedback, plan, and reporting permissions from `IdentitySeeder`. Cycle management is a separate grant; calibration and final approval are independent permissions that should be assigned to different authorized reviewers. The superadmin has access to all module actions.

Create a monthly, quarterly, biannual or annual cycle and set goal/competency weights that total 100%. Open the cycle to create reviews for active HR employees and capture the current manager assignment. Each employee account must be linked to an active employee record to submit their own appraisal. The employee submits a narrative, 0–100 self score, competency ratings and up to three SMART goals in the form. The assigned manager reviews submitted goals, assigns attainment scores and writes a manager assessment. The application calculates a weighted goal/competency score using the cycle weights.

Users with `performance.feedback.manage` can request 360 responses from an active organization member by ERP user ID. Reviewers submit a score and response from **My 360 feedback requests**; response text is encrypted and not displayed in the review screen. Users with `performance.calibrate` may adjust the calculated score and record a reason. A different authorized user with `performance.reviews.approve` signs off the calibrated score. Approved reviews remain in the organization-scoped history.

Users with `performance.plans.manage` can record improvement or development plans and optionally associate a training course. Supporting evidence can be uploaded as PDF, Office documents, images or text up to 10 MB; files are encrypted with `APP_KEY` on the private local disk. Downloads require access to the associated review and are audited. Preserve the production `APP_KEY` and private storage backups together.

The current screens provide a starter KPI library, up to three self-appraisal goal rows, fixed competency categories, internal 360 requests and basic plan records. KPI-to-goal autofill, bulk cycle assignment beyond active employees, employee notifications, configurable competency libraries, external feedback, PIP milestone/follow-up tracking, calibration meetings, file antivirus scanning and analytics trends are not implemented. Set review, evidence, privacy and retention procedures with HR before production use. See the [Module 13 performance guide](../module-thirteen.md).

## Module 14 — Attendance, leave and employee self-service

**Status:** Installed locally. Open Human Resources → **Attendance**, **Leave** or **Self-Service**. Staff with `attendance.self` see their own attendance, leave balance, leave request, timesheet and 360-degree self-service links. Add `attendance.clock` for clock-in/out. Human Resources receives organization-wide attendance management, leave-balance, shift, approval and reporting permissions through `IdentitySeeder`; superadmin can access all actions. Direct managers may review their linked reports when assigned `attendance.view`; approval also requires `attendance.approve` or `attendance.manage` for organization-wide review.

Create leave types, configure an employee's yearly entitlement/carryover/adjustment, add organization holidays, and create weekly shift schedules with grace periods. Active, linked employees can clock in and out once each day. The system records late arrival against an assigned shift and records a schedule exception when clocking in on an unscheduled weekday. HR can enter or correct attendance, including absence and exception statuses.

Employees submit leave requests and timesheet entries. Leave day calculations count weekdays and exclude holidays entered for the organization; requests cannot overlap pending or approved leave, span calendar years, or exceed the available balance. An approval-required leave request stays pending until one eligible manager or HR approver approves or rejects it in **Leave**. The employee cannot approve their own request. Leave types configured without approval are approved on submission. Approved requests count against the available balance. Staff may cancel pending leave or submitted timesheets. Manager/HR decisions are audited. Project task time is tracked separately in Module 15.

The module does not automatically generate absence records, accrue balances, restore employees' HR status after leave, schedule shifts on a rotating pattern, import a Ghana holiday feed, send reminders, or enforce payroll/overtime rules. Configure company entitlements, the holiday calendar, shift policy and retention rules with HR before production use. See the [Module 14 attendance guide](../module-fourteen.md).

## Module 15 — Projects, tasks and team productivity

**Status:** Installed locally. Open Operations & Projects → **Projects**. Access is organization scoped. `projects.view` permits viewing assigned/member projects, `projects.manage` creates projects and workstreams, `projects.tasks.manage` creates work and dependencies, `projects.tasks.assign` permits assigning other users, `projects.approve` signs off deliverables/milestones, `projects.comments` enables collaboration, `projects.attachments` controls encrypted private files, `projects.time.manage` permits broader time entry, `projects.risks.manage` records issues/risks, and `projects.reports.view` provides organization-level summaries. Administrator receives all permissions; Operations receives core project/task/collaboration/time/report access. Review role grants before use.

Create a project with an owner, client, budget and dates. Add team members and workstreams, then create top-level tasks or subtasks with an owner, priority, status, start and due dates, and estimate. Every assigned task sends its owner an in-app notification and an email when they have an email address and mail delivery is configured, including when the creator assigns the task to themself. Use the **Kanban**, **List** and **Gantt chart** switcher on the project page to change views; your selection is kept in the URL. Kanban groups tasks by status. List shows task schedule and dependencies and lets permitted users update task status, priority and dates. Gantt plots dated tasks and milestones across the project timeline; tasks without dates are marked as unplanned. Dependencies are shown by task but are not drawn as connector arrows. Dependencies identify prerequisite tasks and cycles are rejected. Deliverable tasks require approval before completion; a user with `projects.approve` signs off. Milestones can also be marked as requiring approval.

Project members can comment and mention other project members. Task attachments are limited to approved document/image types and 10 MB; file contents are encrypted using `APP_KEY` and stored on the private local disk. Keep the key and private storage backups together. Task owners can log their own time, while `projects.time.manage` grants broader time entry; workload, completion and overdue summaries are available to authorized report viewers. Risks and issues have probability, impact, owner and mitigation fields.

The module does not include client billing, automatic dependency-based scheduling, notifications for mentions, task email reminders, drag-and-drop Kanban, file antivirus scanning, or external project tools. Set approval, access, backup and retention procedures before production use. See the [Module 15 operations guide](../module-fifteen.md).

## Module 16 — Finance and revenue

In the supplied top-level menu, Finance is **Module 9**. The top-level implementation and operating boundaries are documented in the [Module 9 Finance guide](../top-level-module-nine-finance.md).

**Status:** Installed locally. Open Finance → **Dashboard**. All data and number sequences are scoped to the active organization. Administrator/superadmin has all module access; the Finance role has invoice, payment, credit, expense, budget, tax, approval-limit and report permissions. Users can submit their own expense claims without broad finance access. Check organization membership and assigned roles before use.

Create an invoice draft with a customer, dates, currency and the applicable service or department. Use **Add line** for up to 25 line items. Choose an active tax code per taxable line. Tax is added to or included in the price according to the selected code. Submit the draft for independent approval. The requester cannot approve their own invoice. Configured limits apply by approver role and currency; when limits exist, an approver needs a matching role limit. Issue approved invoices to start receivables tracking. The module does not email invoices or create invoice PDFs.

Record receipts against a single issued invoice. The amount cannot exceed its open balance and updates the invoice to part paid or paid. After checking a receipt against your bank/payment statement, mark it reconciled and store the statement reference. This does not import a bank feed or match transactions automatically. Create credit notes against the unpaid balance of an issued invoice; an independent approver may approve and issue them. Reversals of already-paid balances/refunds are not supported.

Employees can submit their own expense claims. Finance users can review claims, approve or reject someone else's claim, and mark an approved claim reimbursed. Maintain active budgets with dates, currency and optional service/department. The displayed variance compares the budget with issued invoice revenue in the date window; expense actuals are not included. Revenue reporting groups issued invoice totals by client, service and department. Authorized Finance users can export invoices to CSV.

Recurring schedules can be weekly, monthly, quarterly or yearly. The scheduled daily command creates due invoices in the approval queue, and advances the next date. Configure Laravel's scheduler on the host and use `php artisan finance:generate-recurring` to run a manual check. A schedule whose creator has been deleted is deactivated.

**Boundaries:** this module is an operational finance register, not a general ledger. It does not perform bank-feed reconciliation, double-entry accounting, foreign-exchange conversion, tax filing, invoice email/PDF generation, refunds, or external accounting synchronization. Review tax treatment, invoice numbering, access, independent approval and accounting export needs with Finance before production use. See the [Module 16 finance guide](../module-sixteen.md).

## Module 17 — Procurement, assets and inventory

**Status:** Installed locally. Open Procurement & Assets → **Procurement Dashboard**. Records are scoped to the active organization. The Administrator role has all module permissions; the Procurement role can submit and review purchasing, receive goods, manage stock and maintain assets. Assign the minimum role permissions needed for each user.

The dashboard is an oversight screen: it lists requisitions awaiting approval, purchase orders awaiting receipt, stock at or below reorder level and disposals awaiting a decision, plus spend by currency. Each queue links to the submenu that owns the records, so supplier, order, stock and asset details are entered where they belong instead of on the dashboard.

Register suppliers under **Suppliers** and retain due-diligence notes. Staff with `procurement.requests.create` submit purchase requests under **Requisitions**; the department list offers the active departments from Organization structure, so create departments there first if the list is empty. A different user with `procurement.requests.approve` approves or rejects requests there or from **Approvals**. Only approved requests can be converted into purchase orders, which are issued under **Purchase Orders** and received under **Goods Receipt**. A request creator cannot approve their own request. Purchase orders and receipts support multiple lines, partial deliveries and discrepancy notes.

Create stock items and locations under **Inventory** before receiving stock purchases. A goods receipt adds the accepted quantity to the chosen location. Transfer movements subtract from the source and add to the destination; adjustments require choosing one location and can add or remove stock. Negative stock is rejected. The inventory screen shows balances at or below their item's reorder level and pages recent movements.

Register assets under **Asset Register** with acquisition details, location and employee custody. Maintain the asset category list on the same screen first: each category you add becomes a choice in the Category dropdown, and the register form only accepts categories from that list, so classification stays consistent across the register. Update assignment/status as custody changes from the same asset row, or hand the asset over from the **Assignments** submenu (asset, employee, optional location and status; blank location or notes keep the current values, and disposed assets cannot be reassigned). Schedule maintenance from the asset row and mark work complete under **Maintenance**. Disposal is a separate approval: submit the request from the asset row, and an authorized approver decides under **Transfers & Disposal**. The requester cannot approve their own disposal, and approval marks the asset disposed and clears its assignee.

Every custody handover is confirmed by the person receiving the asset. Assigning an asset — from **Assignments**, from the asset row, or when registering an asset that already names an assignee — emails that person the full asset details and sends an in-app notification. The email opens **My asset custody**, a personal page that lists the assets assigned to you; review the details, add an optional condition note such as visible damage, and click **Accept custody**. Until then the register and the asset row show **Awaiting acceptance**; afterwards they show the acceptance date. Only the current assignee can accept, the page needs no procurement permission, and reassigning the asset to someone else starts a new handover. If the details are wrong or the item never arrived, do not accept — contact the asset administrator, who can reassign or correct the record.

The spend summary on the dashboard groups purchase orders by currency. **Boundaries:** this is an operational purchasing and asset register, not an accounting or depreciation ledger. It does not compare supplier quotations, enforce budgets, create Finance invoices automatically, provide a supplier portal, scan barcodes, run stocktakes or send supplier communications. Review purchasing limits, independent approval, stock procedures and custody records before production use. See the [Module 17 operations guide](../module-seventeen.md).

## Module 18 — Knowledge bank and AI search

In the supplied top-level menu, Knowledge & Intelligence is **Module 10**. The top-level menu and implementation boundaries are documented in the [Module 10 guide](../top-level-module-ten-knowledge-intelligence.md).

**Status:** Installed locally. Open **Knowledge & Intelligence → Knowledge Bank**. The module stores organization-scoped knowledge spaces, reviewed articles and private documents. Search returns published articles from spaces you can access. See the [Module 18 guide](../module-eighteen.md) for permission setup, AI and SharePoint configuration, and operational limits.

Create a knowledge space, write an article, and submit it for review. A different reviewer must approve it and a separate publisher must publish it. Upload PDF, Word or text documents to an article; the app stores files privately and indexes extracted text when server tools support it. Optional AI answers and Microsoft 365 SharePoint browsing/sync require administrator configuration. SharePoint app credentials are managed in **Integration & API Management → Connectors**. Users with `knowledge.sync.manage` can browse and download from mapped folders using the configured app-only SharePoint grant; this is not limited by each user's own Microsoft account permissions. Synced content remains unpublished until it passes the local review workflow.

## Module 19 — Reports, dashboards and business intelligence

**Status:** Installed locally. Open Knowledge & Intelligence → **Executive Dashboards**, **Custom Reports**, **Scheduled Reports** or **Exports**. Summary cards, KPI definitions, custom reports, CSV export and print output use organization-scoped data and source-level report permissions. See the [Module 19 guide](../module-nineteen.md) for setup, permission names, schedules and limits.

Custom reports support approved fields, grouping, measures and filters. CSV files open in spreadsheet applications; native XLSX is not included. Browser print can save a PDF. Schedule definitions can be saved and paused, but automated scheduled email delivery is inactive pending approval for sending cross-module report data outside the ERP.

## Social media planning and lead capture

Use **Social Media Management** to plan content, add private assets, record social interactions, assign owners, and review posts internally. Lead connectors can bring supported inbound submissions into CRM. Post approval and response notes remain inside the ERP. Open the [Social Media Management guide](../module-three-social-media.md) for the full menu and procedures.

## External journeys

| Audience | How they enter | What staff check |
| --- | --- | --- |
| New staff member | Opens the invitation sent by an administrator and sets a password | Confirm active organization and role after activation. |
| Campaign visitor | Opens a published landing page for an active campaign | Review the new lead in CRM and confirm source, campaign and contact preference. |
| Support requester | Submits the organization's public support form, then opens the private ticket access link | Use public replies for requester communication and internal notes for staff discussion. |
| Job applicant | Applies from a published vacancy. Assigned candidates use separate assessment and offer response links. | Review the application, assessment result or offer response in Recruitment. |
| Client contact | Uses access issued from an active contract | Check which onboarding items and files are marked client-visible before issuing access. |
| Employee receiving an asset | Opens **My asset custody** from the assignment notification | Verify the tag, location and condition before acknowledging custody. |

## Modules 20–22 — Cross-cutting operations

Modules 20–22 are installed locally. Follow their respective [Module 20](../module-twenty.md), [Module 21](../module-twenty-one.md), and [Module 22](../module-twenty-two.md) guides for enabled features and boundaries. Connector settings includes the Facebook, Google Ads, WhatsApp, LinkedIn and Snapchat lead connectors, read-only Google Analytics 4 reporting, read-only Google Search Console access verification with Search & SEO reporting, sitemap listing and sampled URL inspection, read-only SEO, advertising and analytics platform connectors (Bing Webmaster Tools, Semrush, Ahrefs, Moz Pro, Google PageSpeed Insights, Chrome UX Report, Google Ads, Meta Ads, LinkedIn Ads, TikTok Ads, Microsoft Advertising, X Ads, Snapchat Ads, Microsoft Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare), and a manual one-way HubSpot contact import. Google and HubSpot OAuth setup is restricted to super administrators for shared app credentials, with organization-scoped connections. Platform connectors use per-connection encrypted API keys or tokens; the retired Bing Webmaster SOAP/POX APIs are not called, and the Bing connector uses the documented JSON API with an API key. Facebook has a read-only Page credential check; the other lead connectors display local configuration and do not confirm external webhook delivery. Backup creation/restoration, continuous host monitoring and approved retention policy remain operator responsibilities. The connector and API pages are documented as **top-level Module 13** in the [Integration & API Management guide](../top-level-module-thirteen-integration-api-management.md).

## Daily and periodic routines

| Frequency / person | Routine |
| --- | --- |
| Daily / staff | Confirm active organization; review permitted follow-ups; update lead details/activities; sign out on shared devices |
| When staff join / administrator | Confirm organization/team structure; invite user; assign least-needed roles/scope; verify activation and assignments |
| When staff move / administrator | Reassign department/team/position/manager/cost split; review scopes and direct permissions; expect session revocation |
| When staff leave / administrator | Suspend/deactivate the account; reassign responsibilities and record ownership as appropriate; review delegations and sessions |
| Periodically / reviewer | Inspect assigned access reviews, record evidence and notify administrator for completion |
| Periodically / administrator | Review privileged roles, direct permissions, session/login activity, unused reference/structure records and health indicators |
| Before organizational changes / administrator | Identify child records and members; plan reassignment before deactivation |
| Before import / administrator | Review source file, mapping, preview and existing category/code updates |

## Troubleshooting

| Symptom | Action |
| --- | --- |
| Cannot sign in | Check email/password; complete enrolled MFA; ask administrator about invited/suspended/inactive status; wait before retrying if rate-limited |
| Password-reset email does not arrive | Check spam and address; ask operator to verify SMTP delivery; the reset page deliberately does not disclose account existence |
| Invitation expired or delivery failed | Administrator opens the existing invited account and resends; use the newest link |
| Authenticator codes rejected | Check device time and current code; use an unused recovery code; request an administrator reset if recovery is exhausted |
| Session ended after an edit | Sign in again; access/password/role/team/department changes can deliberately revoke sessions |
| Menu/action missing | Check permissions, active organization and enabled module; planned modules have no screens |
| Department/team manager absent | Ensure the intended manager is an active member of that organization |
| Team or position rejected | Check its organization/department and availability against the person's assignment |
| Circular relationship rejected | Remove the loop; a manager/parent cannot ultimately report back to their own descendant |
| Cannot deactivate a record | Reassign active people and dependent child records/allocations first |
| Allocation rejected | Use distinct active centres in the same organization; enter up to two decimal places; total exactly 100% |
| Import rejected | Check file format/limits, headers, mapping, category/code/label, country parents and active values; generate a fresh preview |
| Review cannot complete | Record every decision; refresh stale snapshots and decide again; confirm an active Administrator will remain |
| Microsoft sign-in unavailable | Ask the operator to check whether Microsoft sign-in is enabled and your ERP account is linked to the correct Microsoft identity |
| Maintenance message | Wait for the announced window; an administrator can access recovery configuration |
| Expired session / 419 | Reload the page, sign in if needed, then retry from a fresh form; do not blindly resubmit irreversible actions |
| Forbidden / 403 | Ask an administrator to review authorization; changing the URL does not grant access |
| Missing page / 404 | Check the application's base URL and whether the module/record exists and is enabled |
| Search & SEO refresh fails | Select the affected property and retry the settled figures load. If the error persists, use **Integration & API Management → Connector settings** to verify access for that Search Console property. A successfully loaded window can contain zero results. |
| Worker/scheduler unhealthy | Refer to the operator; refreshing the screen does not start host services |

When escalating, provide the page name, time, active organization, record reference and displayed error. Do not send passwords, setup keys, recovery codes, invitation/reset links or client secrets.

## Administrator setup checklist

- Confirm company profile, branding, presentation time zone, currency and date preferences.
- Maintain legal entities and operating organizations using real company information.
- Grant initial manager memberships before selecting management owners.
- Create departments, branches, teams, positions and cost centres.
- Assign staff, reporting lines, approval overrides and approved cost splits.
- Verify role permissions and record scopes with representative staff accounts.
- Add required reference data and lead custom fields; review number sequences.
- Confirm SMTP invitation/reset delivery with approved recipients.
- Configure and accept Microsoft sign-in only when ready; retain intended MFA policy.
- Assign and complete an initial access review.
- Check health indicators and arrange scheduler/worker operation when required.
- Perform business acceptance testing before commissioning the deployment.

## Glossary

| Term | Meaning |
| --- | --- |
| Legal entity | Registered company/legal structure with its own registration details |
| Organization | Operating unit that owns memberships and business records |
| Department | Functional unit within an organization |
| Branch | Office or operational location |
| Team | Primary work group attached to an organization and optionally a department |
| Position | Job title/grade/description and structural reports-to position |
| Reporting manager | Person's line manager within an organization |
| Approval manager | Optional separate organizational approver; otherwise reporting manager is used |
| Cost centre | Organizational cost/revenue allocation unit; not an accounting ledger |
| Role | Named permission bundle assigned to a user |
| Direct permission | Permission assigned separately from roles |
| Scope | Boundary determining which records a user can access |
| MFA / TOTP | Additional time-based authenticator verification |
| Entra | Microsoft identity service used by the optional SSO integration |
| Delegation | Temporary authority to act for an eligible approval principal |
| Access review | Evidence-backed recertification of a snapshot of user privileges |
| Sequence | Rules used to allocate unique references for supported records |
| Audit | Recorded actor/action and available before/after evidence |

## Privacy policy and terms of service

Two legal documents are published with the application and are readable without signing in:

- **Privacy policy** — `/legal/privacy`. Covers what the workspace records about staff, candidates, customers and visitors, why it is used, cookies and sessions, who can see a record, service providers, retention, security, your rights and the contact route.
- **Terms of service** — `/legal/terms`. Covers account and invitation rules, acceptable use, organization data ownership, integrations, availability, security responsibilities, intellectual property, suspension, liability, governing law and how changes are announced.

Both pages have a sticky "On this page" contents list, a link to the other document, and a print stylesheet that strips the shell so the page can be filed or attached to a contract. Links to both appear in the sign-in footer, the workspace footer, the top-right account menu and on each other.

Administrators keep the wording accurate through the settings the pages read live: **Administration → Settings → General** under **Company name** and **Contact email**. The company name fills every `{{company}}` placeholder; the company email fills `{{contact}}`. When no company email is set, the pages tell readers to contact their organization administrator instead, so do not leave it blank on a live system. The "Last updated" date comes from the maintained file rather than a manual edit.

The wording lives in `docs/legal/privacy-policy.md` and `docs/legal/terms-of-service.md`, rendered by the application. Review both when a module, connector, retention rule, permission model or hosting arrangement changes, and ask the organization's legal adviser to confirm jurisdiction-specific wording — the supplied text describes how the software behaves and does not replace legal review. Do not add credentials, API keys or personal records to these files.

## Technical and commissioning notes

Operators, rather than everyday users, maintain `.env`, application deployment, database access and background services. Administrator account credentials remain in the database; connection secrets remain in environment configuration.

MFA enrollment requirements and Microsoft sign-in are deployment settings. Already enrolled authenticators still protect sign-in. Operators can verify mail and Microsoft sign-in configuration status from the identity administration area.

Run host scheduler/queue services when commissioning, verify real mail delivery and Microsoft tenant authentication, and arrange backups/restore checks and business acceptance. Application installation alone does not certify those operations. Existing credentials must be preserved; never run `migrate:fresh` against the existing installation.

Use the [module directory](#find-your-module) for operating procedures and the [module roadmap](module-roadmap.md) for requirements references.

**Guide maintenance:** update this guide and its roadmap when modules, labels, permissions, limits or external configuration change. It reflects repository behavior at the edition date, not a guarantee that all future specification requirements are implemented.
