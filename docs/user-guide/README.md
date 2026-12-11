# GWO SEVO ERP — User Guide

Updated 10 December 2026 for staff, supervisors, reviewers and administrators.

[Open GWO SEVO ERP](https://erp.gwosevo.com)

## Find your module

In the ERP sidebar, select **User manual**. Open a guide from **Module guides**, or use **On this page** to jump within the current guide. **Module references** lists the detailed operating and setup guides. The directory below follows the ERP sidebar order. Your role, active organization and enabled modules determine which areas appear in your workspace.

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

Older guide titles retain their original reference numbers. Use the module name when looking up a page in the ERP. The [module catalogue and roadmap](module-roadmap.md) records the original requirements and operating limits.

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
- Use the [module directory](#find-your-module) to find the sidebar group for a task. Connector setup is available from **Integration & API Management**, with some provider settings in the module that uses them.

- Click a group heading to expand it. Other groups collapse automatically; the current section opens on page load.
- On desktop, use the top-left menu button to switch between the full sidebar and the icon rail. The browser remembers that preference. Hover over a compact icon to see its label.
- On mobile, use the menu button to open navigation. Close it with the close button, the overlay or Escape.
- Press **Ctrl K** or **Cmd K**, or choose **Quick navigation**, then type a page name. Use arrow keys and Enter to choose a result; Escape closes the dialog.
- Colored tabs open related sections. The selected tab is highlighted. Animations follow your operating system's reduced-motion preference.
- When an active-organization selector appears, choose the organization and click **Switch** before entering records for it. Staff can switch among their active memberships. Administrators can switch to any active organization. The switch returns you to **My Dashboard**.
- Use the top-right account menu for **My security**, **Privacy policy**, **Terms of service** and **Sign out**. The same two legal links sit in the workspace footer. Sign out when leaving a shared workstation. Direct visits to `/logout` are also supported for bookmarked sign-out links and sign the user out before opening the login page.

### Save, search and confirm

Use the search form to filter a list. Page links appear below paged results, and lists with page-size support follow the setting in **Administration → Settings → Preferences**. Scroll wide tables sideways on small screens.

Correct the fields named in any validation message and submit the form again. Check the success notice after saving. For actions that show a confirmation prompt, read the consequence before choosing **Confirm change** or **Cancel**.

Use your browser's print command to print or save the current manual page as a PDF. Open each module guide separately when you need its own printout.

### My Calendar and external calendars

Open **Workspace → My Calendar** to manage your personal events and view assigned task and approval deadlines. After an administrator configures the provider apps in **Integration & API Management**, connect your own Google Calendar or Outlook account from this page. Personal events sync in both directions; task and approval deadlines are published from the ERP and remain ERP-controlled. Choose **Sync now** for an immediate update, or rely on the five-minute scheduler when the site's Laravel scheduler is running. Disconnecting preserves your ERP events but does not remove existing provider-side events. See the [Workspace guide](../module-one-workspace.md#my-calendar) and [Integration & API guide](../module-twenty-one.md#google-calendar-and-outlook-sync) for setup and limits.

## Roles and access

| Person | Typical work | Access boundary |
| --- | --- | --- |
| Administrator / superadmin | Full application access, including system settings, users/roles, organization structure and all module actions | Active Administrator, Super Admin and Superadmin roles have privileged access. Feature availability still follows deployment settings. |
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

These settings control presentation and company details. They do not rename legal-entity records or change database login credentials. The time zone and date format control the screens that use the system presentation settings.

### Branding

1. Open **Branding**.
2. Upload an approved PNG, JPEG or WebP logo if replacing the supplied GWO SEVO identity.
3. Set the accent color and login message; maintain document header/footer settings where shown.
4. Save, then inspect the login screen and a reference-data printout.
5. Use the logo-removal option if returning to the default identity.

Outbound email carries the same identity: the header shows the company logo, and the closing line, footer and sender name show the company name from **General**, so an invitation, password reset, ticket update or report notice never arrives looking like framework mail. A PNG or JPEG upload replaces the logo in email as well; WebP is used on screen but not in email because Outlook does not display it, so email keeps the supplied GWO SEVO mark until a PNG or JPEG is uploaded. A mail client cannot read a server file path, so the image is fetched from the workspace URL — keep that URL reachable from outside the office network and send yourself a test message after changing the logo.


The shared interface uses GWO SEVO imagery, fonts and green/red/yellow accents. Branded PDF output currently uses the browser's Print / Save as PDF function.

### Preferences

Open **Preferences**, select a three-letter currency code, financial-year starting month and page size, then save. The page size applies to lists that use the shared preference. Some registers use a fixed page size. Currency and financial-year preferences apply where the relevant screen uses them.

### Module availability

Open **Modules** to see availability and configuration. Use the toggle for available optional modules. Disabling a module hides its menu links and blocks its protected workflows. System administration, identity and organization remain required.

### Custom lead fields

1. Open **Custom fields**.
2. Add a lead field with a permanent key, label and supported type: text, number, date or select.
3. For a select field, provide its allowed options. Mark it required only when users can supply the information.
4. Activate and save the field.
5. Open a lead form and check the new field.

Keys and types are immutable. Edit labels/options and availability through the existing record. Required fields are validated on lead saves. Deactivation retains previously stored values. This screen configures lead fields.

### Reference data

Open **Reference data** to maintain countries, regions, industries and customer categories. Use uppercase codes with letters, numbers, underscores or hyphens. Add a country before a region that references it. Edit labels or deactivate obsolete entries instead of inventing replacement codes for the same meaning.

Example: create country code `GH`, label `Ghana`; then create a region linked to country code `GH`.

### Number sequences

1. Open **Numbering**.
2. Select the record sequence and review its current prefix, padding and next value.
3. Make an approved change and save.
4. Check the reference generated for the next new record.

These sequences are shared across the installation for record types that use them, including leads, customer accounts, tickets and invoices. Invoices receive a reference when the draft is created. The next value can only move forward. Existing records keep their references.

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

1. Choose **Invite user**.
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

When a user can open a page but cannot perform an action, check the action grant separately from the view grant. For example, viewing CRM Reports and exporting them require different permissions.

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

Open **Administration → Users & access**, then choose **SSO & email**. Microsoft sign-in requires the operator to configure the provider application, exact registered callback and user identity links. When enabled, users must have explicit Entra tenant/object-ID links; matching email addresses alone do not link accounts or create users. Local MFA still applies to enrolled accounts.

Use **SSO & email** to review the configured mail transport. Verify invitation and reset delivery with an approved test account and check its inbox.

### Approval delegation

1. Open **My access reviews** from the top bar, then choose **Approval delegation** in the identity tabs.
2. Select the delegator and delegate. A normal user delegates their own eligible authority; administrators can manage eligible principals.
3. Choose the supported approval permission, start/end time and a clear reason.
4. Save and inspect its scheduled/active/expired/revoked state.
5. Revoke the delegation when it is no longer needed.

The maximum duration is 90 days. Both parties need eligible organization membership and the principal must hold the relevant authority. Delegation never expands record visibility or general role permissions. Select **CRM approval** in the delegation form. The generic approvals workflow can honor an eligible delegate for the assigned approver in the same organization.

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

Open **CRM & Customer Management → Leads** to capture, assign, qualify and convert leads. Use **Accounts**, **Contacts** and **Segmentation** for customer records and saved lead filters. Leads, activities and reports follow your active organization and record scope.

Supported inbound sources include Facebook Lead Ads, Google Ads Lead Forms, the first WhatsApp Business message per contact and mapped business number, LinkedIn Lead Gen Forms and Snapchat Lead Ads. Configure them under **Integration & API Management → Connector settings → Lead Capture**. Check each imported lead's source and owner and record marketing opt-in only when you have consent evidence.

[CRM module guide](../module-two-crm.md) · [Lead connector setup](../module-twenty-one.md#social-lead-connector-setup)

### Capture a lead

1. Choose **Capture lead**.
2. Enter the contact and company details, source, and optional source detail. Add custom fields when configured.
3. Save. The system creates a reference, calculates fit and engagement scores, detects possible duplicate contacts, and assigns the lead by matching rule or round-robin when an eligible owner is available.

Choose the source that describes how the lead arrived. **Lead Sources** lists the available sources, including any configured for your organization. Source detail can identify the event, referring person or campaign. Website and API captures are provided by signed/authorized server integrations; a source label alone does not create an integration.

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

Open a qualified lead profile and use its conversion action. Conversion creates or reuses an account and creates the linked contact and opportunity. Disqualify a lead with a reason when it should not proceed. Archive records to remove them from normal lists without deleting their history; authorized users can restore them.

### Reports

Open **CRM Reports** for lead totals by source and status, conversion rate, ageing bands and owner productivity. Metrics and CSV export respect your record scope. CSV export requires the separate export permission.

## Module 05 — Sales pipeline and opportunities

Open Commercial & Sales → **Opportunities** or **Pipeline**. Records, forecasts and reports are restricted to your active organization and opportunity access scope.

### Configure the sales catalog

Open **Commercial & Sales → Service Catalogue** with catalogue management access. Add your organization’s approved service lines and packages, using unique codes. Review stage labels, order and default probability. Move opportunities out of a stage before deactivating it.

Set up quotas under **Commercial & Sales → Targets**. Select exactly one person or team and define the target period and revenue/pipeline amounts. Reports compare authorized won revenue and open pipeline for the target period.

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

Open Commercial & Sales → **Quotations** or **Contracts**. Access follows your active organization and opportunity data scope. See the [Module 06 operations guide](../module-six.md).

Create a quotation from an opportunity. Add fixed, recurring, usage-based or negotiated pricing lines, then submit the draft with a justification for independent approval. Approved and rejected quotes are preserved; make changes by creating a new version. Use **Print / Save PDF** for a customer-ready quote.

If a quotation or price-list proposal returns with validation errors, correct the fields listed in the error notice. The form retains the submitted rows, and you can add more before resubmitting.

Create a contract draft from an approved quote. Add its term, renewal date, SLA, deliverables and approved template, then upload the signed agreement before activating it. Maintain onboarding checklist items and private documents; explicitly mark material client-visible before generating an expiring client link. Handover requires all checklist items complete or approved, and another user must accept it.

The system sends renewal reminders for active contracts within 30 days and lets authorized users create a linked renewal opportunity. Run the host Laravel scheduler daily. The module does not calculate tax, execute electronic signatures, or supply legal contract language or pricing thresholds. Configure company-approved templates, pricing rules and role permissions before live use.

## Module 07 — Contact centre and VitalPBX

Open Customer Experience → **Contact Centre**. Records and matching are scoped to the active organization.

The screen provides call and queue summaries, inbound/outbound/missed/abandoned call logging, customer matching by phone, disposition notes and follow-up time, agent extension mappings, agent availability, QA forms and 0–5 evaluation scoring. `calls.view` grants view access; `calls.disposition` allows call logging and disposition; `calls.configure` manages PBX profiles and mappings; `calls.qa.manage` manages QA; and `calls.recordings.view` grants access to recording references and playback. Administrator receives all permissions; Support gets view/disposition; Operations gets view/disposition/supervise. Review role assignments before use.

To commission a provider, an authorized user creates a PBX profile. The webhook signing secret is shown once in the success message; store it in the approved PBX configuration. Set the approved HTTPS API base URL, then activate the profile to accept signed inbound events at `/api/v1/pbx/{connection}/events`. Requests use `X-PBX-Timestamp` and `X-PBX-Signature`, where the signature is HMAC-SHA256 over `<timestamp>.<raw request body>` using the profile secret; timestamps must be within five minutes. Events are rate limited. The supported payloads are `call.completed` and `agent.activity`; consult the integration owner before mapping VitalPBX/Asterisk events to them.

**Provider commissioning remains required:** configure the VitalPBX HTTPS API key and tenant in `.env` and map each ERP user to their own extension. Active Administrator/superadmin accounts can dial; regular users need `calls.dial`. **Click to dial** rings the selected user's mapped extension first; after they answer, VitalPBX calls the entered destination. The API key stays on the server. The known CDR `getRecordingAuthParam()` exception is raised by VitalPBX and must be corrected by the PBX vendor/update path.

In **VitalPBX extensions**, set **Lookback (days)** next to **Sync call history** to import completed calls. **Sync extensions** is on the same row and refreshes the directory. The scheduled import runs every five minutes when the Laravel scheduler is active. The last successful sync timestamp advances only after all pages are processed. If a manual import exceeds 100 pages, enter fewer days and retry. See the [Contact Centre and VitalPBX module guide](../module-seven.md) for setup and troubleshooting.

**Customer Experience → Recordings** lists the call MSISDN and the CDR reference for each recording. To fill in references for previously imported calls, re-sync the relevant lookback period. Select **Play** beside an available VitalPBX recording to open the audio controls next to the button.

Use **Contact Centre → PBX profiles** to add, edit, or delete a profile and manage signed events. This section requires `calls.configure`. Compare profile numbers and mapping counts when two profiles have the same name. Deleting a profile removes its extension mappings and keeps previously imported calls.

**Live Monitoring** shows the last reported extension state. If a mapped extension shows **Waiting for activity**, check that signed events are enabled and that the VitalPBX relay sends activity for that profile and extension. Call history sync can succeed independently. See [Connect Live Monitoring to VitalPBX](../module-seven.md#connect-live-monitoring-to-vitalpbx).

Use **Log call** to enter the event and number details. The ERP attempts an exact phone-digit match against the active organization. Verify caller identity before linking the call to a customer. The **Call records** filters and **Filter** button share one row in Contact Centre and on the dedicated Call Records page. In Contact Centre, use **Edit disposition** on the call's row to enter an outcome, notes, or follow-up. Supervisors create a quality form using one criterion per line, then score each criterion from 0 to 5.

## Module 08 — Customer support and ticketing

Open Customer Experience → **Tickets**. Access is scoped to the active organization and controlled by `tickets.*` permissions.

Create a ticket with requester details, category, priority, related CRM contact/account, or a call record. Assign a team and agent, update the lifecycle (open, assigned, in progress, waiting, resolved, closed), and add customer-visible replies or internal notes. Attachments are stored on the private local disk and downloaded only by authorized organization members or through the ticket's customer portal link.

Administrators or users with `tickets.manage` add categories and set response/resolution targets by priority. Targets are elapsed minutes, begin at ticket creation, and apply to new tickets. The scheduled `tickets:check-sla` command records each breach once and routes the ticket to its escalation owner. Keep the Laravel scheduler running (`schedule:run` once per minute) for breach detection. The ticket list summarizes open, unassigned, breached, reopened and average resolution hours.

Use the **customer portal submission link** `/support/submit/{organization-code}` for unauthenticated requests. The requester receives a private bearer link after submission; anyone holding that link can read public ticket messages, reply, download public attachments and submit satisfaction feedback after resolution. Treat the link like a password. Internal notes remain hidden.

Authenticated integrations can create tickets at `POST /api/v1/tickets` using a Sanctum token for an active user with `tickets.create` in the active organization. An email-to-ticket service can forward parsed mail to this endpoint with `channel=email`; this ERP provides the secure intake API, while mailbox polling/forwarding remains part of the operator's mail setup. Call-centre agents can link a ticket to an existing call record on creation.

Attachments are limited to five per message, 10 MB each, with PDF, common image, text/CSV, Word and Excel formats. The standard local disk is private; configure encrypted private storage and backups for production. SLA calculations use elapsed time rather than business calendars. Ticket creation, assignment changes, public replies, and status changes notify the requester in-app and by email. Open in-app alerts from the notification bell or **Workspace → Notifications**. In-app requester notifications go to an active user in the same organization whose email matches the requester; external portal-only requesters receive email. Assigned agents get in-app and email notifications on assignment, reassignment, or SLA escalation. Internal notes and attachments are excluded from requester notifications. Portal links are bearer credentials.

## Email activity log

If an invitation, reset or notification does not arrive, ask the operator to check email activity and provider delivery using the approximate time and type of message. Operator logs can contain addressing details and subjects. Share troubleshooting details through an approved channel.

## Module 09 — SMS and communication management

Open **Customer Experience → SMS**. Sending, managing templates, recording consent and managing campaigns require their respective permissions.

1. Confirm the active organization. In the **Consent register**, record each recipient’s opt-in and the evidence source. An opt-out blocks subsequent sends to that recipient.
2. Use an active template for the appropriate category or enter the approved message. For a transactional message, optionally link a CRM contact or ticket. Campaigns accept up to 5,000 entered numbers and can be scheduled.
3. Check message history. **Submitted** means TXTConnect accepted the request. Handset delivery is not tracked. **Failed** messages can be retried manually while consent is active, up to three total attempts.

The operator configures TXTConnect and the approved sender, runs a worker for the `sms` queue, and keeps the scheduler running for scheduled campaigns. The ERP Horizon supervisor processes `default` and `sms` when the application queues jobs in Redis. See the [SMS setup and reporting guide](../module-nine.md).

## Module 10 — Marketing campaigns and lead generation

Open **Marketing & Digital Analytics** for campaign work and reporting. Select the active organization before creating a campaign, reviewing a connector, or comparing figures.

| Page | What to do there |
| --- | --- |
| **Marketing Dashboard** and **Campaigns** | Set the objective, channel, owner, dates and budget. Add tasks and record actual spend. Optional CRM audience filters evaluate current records within your access scope. |
| **Landing pages** | Save a draft and publish when ready. The public form accepts submissions when the page is published and the campaign is active. Check the resulting lead and source in CRM. |
| **Affiliates & referrals** and **Contact preferences** | Maintain referral codes and reference commission rates. Record the source of email or SMS consent or withdrawal. SMS withdrawals update the SMS suppression register. |
| **Website & App Analytics** | Choose a connected GA4 property or product and period. Review coverage and capture time before interpreting changes. Realtime uses its own permission. |
| **Reports & sync health** | Check failed or stale GA4 reads, queue a read if authorized, and manage saved reports, downloads and permitted delivery schedules. |
| **Search & SEO** | Select a Search Console property, check **Window** and **Last load**, and review stored Search overview, Queries, Pages, Devices and Countries. **Sitemaps** lists provider results. **URL inspection** checks one URL on demand with inspection permission. |
| **Advertising** | Review Google Ads and Meta Ads figures and attribution windows. Consolidated spend requires approved exchange rates for the amounts in scope. |
| **Connector Insights** and **Connector Reporting** | Use Insights for the latest stored reading by group and Reporting for an account’s reading history or leads delivered through supported connectors. Access also checks your connector-category permissions. |
| **Attribution** | Compare the lead cohort, select one credit model, then reconcile the attributed amounts with Finance. Link invoices to opportunities through **Deal ID** where applicable. |
| **Executive Dashboard** | Review figures and coverage, manage targets or alert rules where authorized, and review source figures before approving AI insights for briefings. |

Campaign updates here affect ERP records. Measurement integrations read from providers. Publishing ads, managing bids and sending campaign messages happen through their respective systems.

[Marketing workflows and permissions](../top-level-module-twelve-marketing-digital-analytics.md) · [Analytics reference](../module-ten.md) · [Search Console refresh results](../top-level-module-twelve-marketing-digital-analytics.md#search-console-refresh-results)

## Module 11 — Human resources and employee records

Open Human Resources → **Employees**. The Human Resources role receives the Module 11 permissions when `IdentitySeeder` runs. The active Administrator/superadmin can also access all HR functions. Other roles must be assigned `hr.view` and only the management permissions they need.

The directory is scoped to an organization. Create an employee record with an employee number, employment type/status, work contact details and assignment. Link an ERP account only when the employee is an active member of that organization. Department, team, branch, position and manager are stored as HR assignments; maintain the separate Organization structure membership when you need those values to govern ERP access.

Personal and emergency details require `hr.sensitive.view` / `hr.sensitive.manage`. Contract terms and disciplinary case content use encrypted database casts and separate restricted permissions. Employee documents are encrypted with the application key and stored on Laravel's private local disk; only users with `hr.documents.view` can download them. Preserve the production `APP_KEY` and encrypted private storage backups together. A key loss makes encrypted HR details and files unreadable.

Add employment contract dates and renewal dates to see upcoming renewals. Record job changes, add onboarding/offboarding checklist tasks, maintain training courses and employee completion/certificate records, and use the reports for headcount by status, average recorded tenure and a simple 12-month turnover percentage.

Marking an employee **Terminated** does not deactivate a linked ERP login. Use Administration → **Users & access** to suspend or deactivate that account; this keeps access revocation, session termination and the protected last-administrator recovery rule in the identity workflow. Checklist creation is manual; the module does not auto-create tasks or perform payroll, attendance, leave balances, asset transactions, or HR approvals.

The application encrypts HR restricted fields and uploaded files using `APP_KEY`. Review applicable employment, privacy, retention, and access policies before production use; limit document and disciplinary-case permissions to authorized HR staff.

## Module 12 — Recruitment and assessments

Open Human Resources → **Recruitment** or **Assessments**. The Human Resources role receives candidate, interview, assessment, offer-management and hiring permissions when `IdentitySeeder` runs. Requisition approval and offer approval are separate grants. Assign `recruitment.view` and `recruitment.applications.view` with `recruitment.requisitions.approve` or `recruitment.offers.approve` to the appropriate independent approvers.

Submit and approve a hiring requisition before creating a vacancy. Publish the vacancy to make its public careers page available. Applicants must agree to the recruitment use notice; candidate profile details and resumes are stored encrypted. Recruiters with `recruitment.applications.view` can review applicants and resumes; `recruitment.applications.manage` permits stage changes and screening notes.

Create interview schedules and record scores with `recruitment.interviews.manage`. Create a timed assessment template with one question or criterion per line, assign it, and share the candidate link shown after assignment. Practical and speech assessment uploads are encrypted. Assessors score submissions manually; there is no automated speech transcription, integrity monitoring or automatic score calculation.

Offer terms require an authorized approver. After approval, the generated response link is shown once for HR to share using the organization's approved communication process; the application does not email candidates. Convert only an accepted offer to an HR employee record. The new record begins in preboarding and does not create a login automatically. Use the applicant funnel and average time-to-hire report for organization-scoped summaries.

Candidate data is encrypted using `APP_KEY`. The system records consent but does not enforce a retention period or automatically purge candidate records. Set the organization's privacy, retention and assessment policies before publishing vacancies. See the [Module 12 recruitment guide](../module-twelve.md) for the detailed workflow and permissions.

## Module 13 — Performance management and appraisals

Open Human Resources → **Appraisals**. The Human Resources role receives cycle viewing, self and manager review, KPI, feedback, plan, and reporting permissions from `IdentitySeeder`. Cycle management is a separate grant; calibration and final approval are independent permissions that should be assigned to different authorized reviewers. The superadmin has access to all module actions.

Create a monthly, quarterly, biannual or annual cycle and set goal/competency weights that total 100%. Open the cycle to create reviews for active HR employees and capture the current manager assignment. Each employee account must be linked to an active employee record to submit their own appraisal. The employee submits a narrative, 0–100 self score, competency ratings and up to three SMART goals in the form. The assigned manager reviews submitted goals, assigns attainment scores and writes a manager assessment. The application calculates a weighted goal/competency score using the cycle weights.

Users with `performance.feedback.manage` can request 360 responses from an active organization member by ERP user ID. Reviewers submit a score and response from **My 360 feedback requests**; response text is encrypted and not displayed in the review screen. Users with `performance.calibrate` may adjust the calculated score and record a reason. A different authorized user with `performance.reviews.approve` signs off the calibrated score. Approved reviews remain in the organization-scoped history.

Users with `performance.plans.manage` can record improvement or development plans and optionally associate a training course. Supporting evidence can be uploaded as PDF, Office documents, images or text up to 10 MB; files are encrypted with `APP_KEY` on the private local disk. Downloads require access to the associated review and are audited. Preserve the production `APP_KEY` and private storage backups together.

The current screens provide a starter KPI library, up to three self-appraisal goal rows, fixed competency categories, internal 360 requests and basic plan records. KPI-to-goal autofill, bulk cycle assignment beyond active employees, employee notifications, configurable competency libraries, external feedback, PIP milestone/follow-up tracking, calibration meetings, file antivirus scanning and analytics trends are not implemented. Set review, evidence, privacy and retention procedures with HR before production use. See the [Module 13 performance guide](../module-thirteen.md).

## Module 14 — Attendance, leave and employee self-service

Open Human Resources → **Attendance**, **Leave** or **Self-Service**. Staff with `attendance.self` see their own attendance, leave balance, leave request, timesheet and 360-degree self-service links. Add `attendance.clock` for clock-in/out. Human Resources receives organization-wide attendance management, leave-balance, shift, approval and reporting permissions through `IdentitySeeder`; superadmin can access all actions. Direct managers may review their linked reports when assigned `attendance.view`; approval also requires `attendance.approve` or `attendance.manage` for organization-wide review.

Create leave types, configure an employee's yearly entitlement/carryover/adjustment, add organization holidays, and create weekly shift schedules with grace periods. Active, linked employees can clock in and out once each day. The system records late arrival against an assigned shift and records a schedule exception when clocking in on an unscheduled weekday. HR can enter or correct attendance, including absence and exception statuses.

Employees submit leave requests and timesheet entries. Leave day calculations count weekdays and exclude holidays entered for the organization; requests cannot overlap pending or approved leave, span calendar years, or exceed the available balance. An approval-required leave request stays pending until one eligible manager or HR approver approves or rejects it in **Leave**. The employee cannot approve their own request. Leave types configured without approval are approved on submission. Approved requests count against the available balance. Staff may cancel pending leave or submitted timesheets. Manager/HR decisions are audited. Project task time is tracked separately in Module 15.

The module does not automatically generate absence records, accrue balances, restore employees' HR status after leave, schedule shifts on a rotating pattern, import a Ghana holiday feed, send reminders, or enforce payroll/overtime rules. Configure company entitlements, the holiday calendar, shift policy and retention rules with HR before production use. See the [Module 14 attendance guide](../module-fourteen.md).

## Module 15 — Projects, tasks and team productivity

Open Operations & Projects → **Projects**. Access is organization scoped. `projects.view` permits viewing assigned/member projects, `projects.manage` creates projects and workstreams, `projects.tasks.manage` creates work and dependencies, `projects.tasks.assign` permits assigning other users, `projects.approve` signs off deliverables/milestones, `projects.comments` enables collaboration, `projects.attachments` controls encrypted private files, `projects.time.manage` permits broader time entry, `projects.risks.manage` records issues/risks, and `projects.reports.view` provides organization-level summaries. Administrator receives all permissions; Operations receives core project/task/collaboration/time/report access. Review role grants before use.

Create a project with an owner, client, budget and dates. Add team members and workstreams, then create top-level tasks or subtasks with an owner, priority, status, start and due dates, and estimate. Every assigned task sends its owner an in-app notification and an email when they have an email address and mail delivery is configured, including when the creator assigns the task to themself. Use the **Kanban**, **List** and **Gantt chart** switcher on the project page to change views; your selection is kept in the URL. Kanban groups tasks by status. List shows task schedule and dependencies and lets permitted users update task status, priority and dates. Gantt plots dated tasks and milestones across the project timeline; tasks without dates are marked as unplanned. Dependencies are shown by task but are not drawn as connector arrows. Dependencies identify prerequisite tasks and cycles are rejected. Deliverable tasks require approval before completion; a user with `projects.approve` signs off. Milestones can also be marked as requiring approval.

Project members can comment and mention other project members. Task attachments are limited to approved document/image types and 10 MB; file contents are encrypted using `APP_KEY` and stored on the private local disk. Keep the key and private storage backups together. Task owners can log their own time, while `projects.time.manage` grants broader time entry; workload, completion and overdue summaries are available to authorized report viewers. Risks and issues have probability, impact, owner and mitigation fields.

The module does not include client billing, automatic dependency-based scheduling, notifications for mentions, task email reminders, drag-and-drop Kanban, file antivirus scanning, or external project tools. Set approval, access, backup and retention procedures before production use. See the [Module 15 operations guide](../module-fifteen.md).

## Module 16 — Finance and revenue

Open Finance → **Dashboard**. Finance records follow the active organization. Invoice references are allocated from the shared invoice sequence when drafts are created. Administrator/superadmin has all module access; the Finance role has invoice, payment, credit, expense, budget, tax, approval-limit and report permissions. Users can submit their own expense claims without broad finance access. Check organization membership and assigned roles before use.

Create an invoice draft with a customer, dates, currency and the applicable service or department. Use **Add line** for up to 25 line items. Choose an active tax code per taxable line. Tax is added to or included in the price according to the selected code. Submit the draft for independent approval. The requester cannot approve their own invoice. Configured limits apply by approver role and currency; when limits exist, an approver needs a matching role limit. Issue approved invoices to start receivables tracking. The module does not email invoices or create invoice PDFs.

Record receipts against a single issued invoice. The amount cannot exceed its open balance and updates the invoice to part paid or paid. After checking a receipt against your bank/payment statement, mark it reconciled and store the statement reference. This does not import a bank feed or match transactions automatically. Create credit notes against the unpaid balance of an issued invoice; an independent approver may approve and issue them. Reversals of already-paid balances/refunds are not supported.

Employees can submit their own expense claims. Finance users can review claims, approve or reject someone else's claim, and mark an approved claim reimbursed. Maintain active budgets with dates, currency and optional service/department. The displayed variance compares the budget with issued invoice revenue in the date window; expense actuals are not included. Revenue reporting groups issued invoice totals by client, service and department. Authorized Finance users can export invoices to CSV.

Recurring schedules can be weekly, monthly, quarterly or yearly. The scheduled daily command creates due invoices in the approval queue, and advances the next date. Configure Laravel's scheduler on the host and use `php artisan finance:generate-recurring` to run a manual check. A schedule whose creator has been deleted is deactivated.

**Boundaries:** this module is an operational finance register, not a general ledger. It does not perform bank-feed reconciliation, double-entry accounting, foreign-exchange conversion, tax filing, invoice email/PDF generation, refunds, or external accounting synchronization. Review tax treatment, invoice numbering, access, independent approval and accounting export needs with Finance before production use. See the [Module 16 finance guide](../module-sixteen.md).

## Module 17 — Procurement, assets and inventory

Open Procurement & Assets → **Procurement Dashboard**. Records are scoped to the active organization. The Administrator role has all module permissions; the Procurement role can submit and review purchasing, receive goods, manage stock and maintain assets. Assign the minimum role permissions needed for each user.

The dashboard is an oversight screen: it lists requisitions awaiting approval, purchase orders awaiting receipt, stock at or below reorder level and disposals awaiting a decision, plus spend by currency. Each queue links to the submenu that owns the records, so supplier, order, stock and asset details are entered where they belong instead of on the dashboard.

Register suppliers under **Suppliers** and retain due-diligence notes. Staff with `procurement.requests.create` submit purchase requests under **Requisitions**; the department list offers the active departments from Organization structure, so create departments there first if the list is empty. A different user with `procurement.requests.approve` approves or rejects requests there or from **Approvals**. Only approved requests can be converted into purchase orders, which are issued under **Purchase Orders** and received under **Goods Receipt**. A request creator cannot approve their own request. Purchase orders and receipts support multiple lines, partial deliveries and discrepancy notes.

Create stock items and locations under **Inventory** before receiving stock purchases. A goods receipt adds the accepted quantity to the chosen location. Transfer movements subtract from the source and add to the destination; adjustments require choosing one location and can add or remove stock. Negative stock is rejected. The inventory screen shows balances at or below their item's reorder level and pages recent movements.

Register assets under **Asset Register** with acquisition details, location and employee custody. Maintain the asset category list on the same screen first: each category you add becomes a choice in the Category dropdown, and the register form only accepts categories from that list, so classification stays consistent across the register. Update assignment/status as custody changes from the same asset row, or hand the asset over from the **Assignments** submenu (asset, employee, optional location and status; blank location or notes keep the current values, and disposed assets cannot be reassigned). Schedule maintenance from the asset row and mark work complete under **Maintenance**. Disposal is a separate approval: submit the request from the asset row, and an authorized approver decides under **Transfers & Disposal**. The requester cannot approve their own disposal, and approval marks the asset disposed and clears its assignee.

Every custody handover is confirmed by the person receiving the asset. Assigning an asset — from **Assignments**, from the asset row, or when registering an asset that already names an assignee — emails that person the full asset details and sends an in-app notification. The email opens **My asset custody**, a personal page that lists the assets assigned to you; review the details, add an optional condition note such as visible damage, and click **Accept custody**. Until then the register and the asset row show **Awaiting acceptance**; afterwards they show the acceptance date. Only the current assignee can accept, the page needs no procurement permission, and reassigning the asset to someone else starts a new handover. If the details are wrong or the item never arrived, do not accept — contact the asset administrator, who can reassign or correct the record.

The spend summary on the dashboard groups purchase orders by currency. **Boundaries:** this is an operational purchasing and asset register, not an accounting or depreciation ledger. It does not compare supplier quotations, enforce budgets, create Finance invoices automatically, provide a supplier portal, scan barcodes, run stocktakes or send supplier communications. Review purchasing limits, independent approval, stock procedures and custody records before production use. See the [Module 17 operations guide](../module-seventeen.md).

## Module 18 — Knowledge bank and AI search

Open **Knowledge & Intelligence → Knowledge Bank**. The module stores organization-scoped knowledge spaces, reviewed articles and private documents. Search returns published articles from spaces you can access. See the [Module 18 guide](../module-eighteen.md) for permission setup, AI and SharePoint configuration, and operational limits.

Create a knowledge space, write an article, and submit it for review. A different reviewer must approve it and a separate publisher must publish it. Upload PDF, Word or text documents to an article; the app stores files privately and indexes extracted text when server tools support it. Optional AI answers and Microsoft 365 SharePoint browsing/sync require administrator configuration. SharePoint app credentials are managed in **Integration & API Management → Connector settings → Configure SharePoint**. Users with `knowledge.sync.manage` can browse and download from mapped folders using the configured app-only SharePoint grant; this is not limited by each user's own Microsoft account permissions. Synced content remains unpublished until it passes the local review workflow.

## Module 19 — Reports, dashboards and business intelligence

Open Knowledge & Intelligence → **Executive Dashboards**, **Custom Reports**, **Scheduled Reports** or **Exports**. Summary cards, KPI definitions, custom reports, CSV export and print output use organization-scoped data and source-level report permissions. See the [Module 19 guide](../module-nineteen.md) for setup, permission names, schedules and limits.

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

### Approvals and notifications

Use **Workspace → My Approvals** for assigned workflow decisions and **Notifications** for your notices. Administrators use **Administration → Approvals** or **Notifications** for workflow stages, rules, templates and delivery history. Continue to use the source module for decisions that change a business record, including leave, purchase requisitions and invoices.

[Workflow and delivery guide](../module-twenty.md)

### Connector setup and API access

Open **Integration & API Management → Connector settings**, switch to the organization that owns the connection, then choose the provider card. Connector-category permissions determine what you can view or manage. Shared provider applications require a super administrator. Use **Status overview** to see local connection state and the latest check. Run a provider-specific check where available, then confirm a permitted sample in the destination module. A local configuration status by itself confirms setup in the ERP.

Use **Disable connection** where supported to pause new provider activity while keeping the saved mapping and history. Use **Integration registry**, **API tokens** and **Health history** when your permissions include those areas.

[Integration & API Management guide](../top-level-module-thirteen-integration-api-management.md) · [Provider and scoped API reference](../module-twenty-one.md)

### Security, backups and monitoring

Use **Administration → Audit** for identity activity and **Backup & Monitoring** for security incidents, health indicators, retention, backup evidence and restore results. The host operator runs the actual backup and restore jobs and monitors service availability.

[Security and continuity guide](../module-twenty-two.md)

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
| Menu/action missing | Check the active organization, module availability and the specific view or action permission. |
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
| Search & SEO refresh fails | Select the affected property and check **Connected properties → Last load**. Confirm access under **Integration & API Management → Connector settings → Configure Search Console → Verify site access**, then retry loading that property. See [Search Console refresh results](../top-level-module-twelve-marketing-digital-analytics.md#search-console-refresh-results). |
| Worker/scheduler unhealthy | Refer to the operator; refreshing the screen does not start host services |

When escalating, provide the page name, time, active organization, record reference and displayed error. Do not send passwords, setup keys, recovery codes, invitation/reset links or client secrets.

## Administrator setup checklist

- Use PHP 8.3 or newer for the ERP runtime and Composer installation.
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

Operators, rather than everyday users, maintain `.env`, application deployment, database access and background services. Maintain credentials in their configured locations, which can include server settings or encrypted connector configuration.

MFA enrollment requirements and Microsoft sign-in are deployment settings. Already enrolled authenticators still protect sign-in. Operators can verify mail and Microsoft sign-in configuration status from the identity administration area.

Run host scheduler/queue services when commissioning, verify real mail delivery and Microsoft tenant authentication, and arrange backups/restore checks and business acceptance. Application installation alone does not certify those operations. Existing credentials must be preserved; never run `migrate:fresh` against the existing installation.

Use the [module directory](#find-your-module) for operating procedures and the [module roadmap](module-roadmap.md) for requirements references.

**Guide maintenance:** update this guide and its roadmap when modules, labels, permissions, limits or external configuration change. It reflects repository behavior at the edition date, not a guarantee that all future specification requirements are implemented.
