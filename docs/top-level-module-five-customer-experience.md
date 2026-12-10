# Top-level Module 5: Customer Experience

Open **Overview** for a summary, then choose the applicable submenu:

1. Contact Centre
2. Live Monitoring
3. Call Records
4. Recordings
5. Quality Assurance
6. Tickets
7. SLA
8. SMS
9. Feedback
10. CX Reports

## Implemented workflows

- **Contact Centre:** call logging, click-to-dial for authorized users, PBX extension mapping and sync, customer matching, call dispositions, follow-up ownership, QA form creation and call evaluation.
- **Live Monitoring:** supervisor view of mapped agent extension availability and recent calls. The page refreshes periodically and shows when PBX activity was last received.
- **Call Records:** organization-scoped, searchable-by-filter call register with direction, queue, status, customer, agent, duration, disposition and follow-up details.
- **Recordings:** play available VitalPBX audio and review the call MSISDN, recording reference, and expiry date for your active organization.
- **Quality Assurance:** configured scorecards and completed evaluation history; authorized reviewers evaluate calls in Contact Centre.
- **Tickets:** staff and customer portal intake, assignment, conversations, internal notes, attachments, lifecycle management and customer portal updates.
- **SLA:** policy setup for response and resolution targets, escalation-owner assignment, open breach queue and breach summaries. Current targets use elapsed time and do not pause for business hours or customer waiting.
- **SMS:** consent-gated and queued SMS through the configured TXTConnect gateway, with status, templates and delivery diagnostics logged to `storage/logs/sms.log`.
- **Feedback:** customer satisfaction scores and comments submitted from a private ticket portal after resolution, with an aggregate rating and low-score follow-up count.
- **CX Reports:** active-organization call, ticket, SLA, QA, satisfaction and SMS totals, limited to the viewer's module permissions.
- **Paged lists:** the agent activity table and recent call list on Live Monitoring are paged, and the availability counters cover every mapped extension rather than the visible page. Page size follows **Preferences → Page size**.

## Handle a call or support case

1. In **Contact Centre**, select the matched customer or lead where available, record the call and disposition, and assign a follow-up when needed. To dial from the ERP, use an authorized user account with a mapped PBX extension and an active profile. The extension has to connect for dialing to proceed.
2. Use **Live Monitoring** to review reported extension states. Use **Call Records** to find the interaction by filter and **Recordings** to play an available audio file. Complete QA from the call workflow using a configured evaluation form, then review the results in **Quality Assurance**.
3. In **Tickets**, create or open a case, confirm the category and priority, assign an owner and link the call if applicable. Use a public reply for the requester and an internal note for staff-only information. Update the status as the case advances.
4. Watch the **SLA** queue and act on escalations. After resolution, use **Feedback** to review customer scores and comments. **CX Reports** summarizes the sources your role may access.
5. In **SMS**, select an approved template or enter the message, check consent, and submit for delivery. Check the recorded outcome before retrying a failed send.

See [Contact centre setup and controls](module-seven.md), [Ticket lifecycle and portal](module-eight.md), and [SMS delivery and consent](module-nine.md).

## Access and integrations

The submenu uses existing permissions: `calls.view`, `calls.supervise`, `calls.recordings.view`, `calls.qa.manage`, `tickets.view`, `tickets.manage`, `tickets.reports`, `sms.view` and `sms.send`. Data queries are scoped to the user's active organization; pages requiring sensitive operations have separate permission checks.

PBX agent activity depends on signed events for mapped extensions. The monitoring page shows the last reported state and activity time. See the [VitalPBX relay setup](module-seven.md#connect-live-monitoring-to-vitalpbx) if extensions show **Waiting for activity**. Call history sync fills in VitalPBX CDR references for recorded calls. Open **Recordings** and select **Play** next to an available recording. The audio controls open beside the button. Ticket SLA checks require the Laravel scheduler. SMS delivery requires TXTConnect credentials and a worker listening on the `sms` queue.

The existing support, contact-centre and SMS migrations and role grants provide the required tables and permissions. This top-level consolidation adds routes and screens but does not reset or reseed application data. See [Module 07](module-seven.md), [Module 08](module-eight.md), and [Module 09](module-nine.md) for detailed provider and operational setup.
