# Module 01 — Workspace

Workspace is the signed-in user's personal starting point. Open its six destinations from the Workspace sidebar group. Personal records are scoped to the authenticated user; team tasks and approval records are additionally scoped to the active organization.

## My Dashboard

The dashboard is an internal staff summary. It opens with the signed-in user's greeting and the current date, then their own open and overdue task totals, approval decisions waiting for them, today's personal calendar events and unread notifications. Cards open the matching Workspace page. Below the summary are module panels allowed by the user's permissions, quick actions for common tasks, recent activity and account controls. Users can show or hide the personal task, approval, calendar and notification cards; that selection is saved to their account. Other organization summaries remain subject to each module's permissions.

The screen is styled as a corporate internal dashboard: data, controls and records only. It carries no promotional banner, stock photography or marketing calls to action, so it stays consistent with the rest of the signed-in workspace.

## My Tasks

Create a task for yourself or an active user in the current organization. Tasks have a title, description, priority, due date, status, and encrypted discussion comments. Users can see tasks assigned to them or created by them, update task status/priority/due date, and comment. Every assignment, including self-assignment, sends an in-app notification and an email when the assignee has an email address and mail delivery is configured.

## My Approvals

The page lists pending requests at the signed-in user's current approval stage and recent approval history. Decisions use the existing approval workflow, which records the decision and optional note and advances the request according to its configured stages. Users only see requests submitted by or assigned to them. Pending requests and approval history are paged separately and show the full pending count, so a growing approval queue never hides work below a fixed row limit; page size follows **Preferences → Page size**.

## My Calendar

Create and edit personal events with a title, description, start/end, all-day flag, and optional reminder. The monthly view also shows assigned task deadlines and approval deadlines with links to those pages. It supports previous/next month navigation and deleting one's own personal event. Due reminders create an in-app notification. The Laravel scheduler must run `schedule:run` every minute for reminders to be delivered on time.

### External calendars

After an administrator configures the Google Calendar or Outlook OAuth app in **Integration & API Management**, open **My Calendar** and choose **Connect** for your own provider account. You can connect one Google and one Microsoft account per user and active organization. Use **Sync now** for an immediate sync; otherwise connected calendars sync every five minutes while the Laravel scheduler is running.

Personal events sync in both directions. Updates are reconciled using the most recent local/provider change; deleting a personal event on either side deletes its counterpart at the next sync. Task and approval deadlines are published from the ERP only. If one is edited externally, the ERP restores its task/approval title, details and due time at the next sync; deleting an external deadline causes it to be published again. Sync failures show an error reference in the application and are recorded without tokens in the integration log.

Disconnecting removes the ERP's credentials and sync mappings but keeps personal events in the ERP and leaves existing provider-side events untouched. Revoke the ERP app separately in the Google or Microsoft account to withdraw provider consent. Microsoft Calendar imports changes from the previous 30 days through the next year; Google Calendar uses the account's primary calendar.

## Notifications

The bell shows the unread count. The notification page lists personal notices with pagination and unread filtering, and lets the user mark notices read or archive them. New notices are checked in the browser every 30 seconds while the app is open and shown as an in-app toast. Preferences are stored per user and organization for configurable notification types. Task assignments always send in-app notices and email when the assignee has an email address and mail delivery is configured; calendar reminders are in-app only. Approval workflow events can also use email and SMS, subject to configured providers, enabled modules, and consent requirements.

## My Profile

Users can update their own display name and phone number. Email and authentication credentials remain managed through the administrator and account security flows. The page links to password/MFA security and notification preferences.

## A daily staff workflow

1. Open **My Dashboard** and check the active organization. Use **Customize dashboard** to choose the summary cards you want on your home page.
2. Open **My Tasks** to review due work. Create a task with an assignee, priority and due date. Return to the task to update its status or add a comment. Keep project work in **Operations & Projects → Tasks** so it stays linked to its project.
3. Open **My Approvals** to review staged requests awaiting you. Read the source request and record the appropriate decision with a note. Use the originating module for decisions managed there, such as quote, leave or invoice approval.
4. Open **My Calendar** to review the deadlines and add personal events. For a connected calendar, check the last sync if an event or deadline is missing.
5. Use **Notifications** to filter unread notices, follow the link in a notice to the work it refers to, and mark or archive notices after review.
6. Open **My Profile** to update your name or phone. For password, MFA and active sessions, use **My security** from the account menu.

For first-time sign-in, organization switching and account access, see [Getting started](user-guide/README.md#getting-started-and-navigation) and the [Identity guide](module-two.md).

## Legal pages

Two public documents are published outside the signed-in shell: the privacy policy at `/legal/privacy` and the terms of service at `/legal/terms`. They are readable without an account because applicants, landing-page visitors and support-portal users need them before submitting anything. Signed-in users see the same wording inside the workspace, with the sidebar intact; guests receive a standalone page with a brand bar, a link to the other document and a print stylesheet.

Links appear in the sign-in footer, the workspace footer, the top-right account menu and on each page. Neither page is part of the sidebar navigation, so the menu order is unchanged.

The wording is maintained in `docs/legal/privacy-policy.md` and `docs/legal/terms-of-service.md`. The company name and company email from **Module 01 → General settings** are substituted into the contact lines, and the "last updated" date is taken from the file itself. Both files describe the module set that is installed, so update them when a connector, retention rule or permission model changes.

## Install and operate

The additive migrations add the profile phone field, saved dashboard widget preferences, Workspace task/comment/calendar tables, and external calendar application, account and event-mapping tables. Deploy the code and run `php artisan migrate --force`. Keep the existing `.env` and `APP_KEY`; no new environment variables are required. For calendar reminders and five-minute external sync, configure the standard Laravel scheduler cron entry (`* * * * * php /path/to/artisan schedule:run`).

The dashboard summary cards are user-configurable. Calendar events are personal rather than shared team calendars, and task reminders beyond assignment notices are not currently sent. These are deliberate current boundaries; approval history and notification delivery reuse the existing automation module.
