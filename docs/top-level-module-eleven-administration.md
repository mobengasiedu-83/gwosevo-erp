# Top-level Module 11 — Administration

**Status:** Available locally, with commissioning boundaries. This guide follows the supplied top-level menu and maps it to the installed ERP administration and governance workflows.

## Menu

1. Organization
2. Departments
3. Users & access
4. Roles
5. Permissions
6. Approvals
7. Notifications
8. Settings
9. Audit
10. Backup & Monitoring

The sidebar shows the Administration group to the active superadmin. Backup & Monitoring depends on the security module and its grants. Connector management has its own **Integration & API Management** sidebar group. These entries use the current administrator access controls; assigning broad administration to additional roles requires an approved role matrix.

## Installed workflows

- **Organization:** browse organizations, legal entities, organization profiles and reporting lines. Organization records can be managed through the organization structure catalogue.
- **Departments:** choose an organization and open its department catalogue. Department relationships are organization-scoped and can be connected to memberships and reporting lines.
- **Users & access:** invite and maintain ERP accounts, assign roles and organization memberships, manage sessions and MFA recovery, and review invitations.
- **Roles:** create business roles, assign permissions, require MFA and protect built-in recovery roles.
- **Permissions:** inspect the permission catalogue and adjust role grants from the role editor. Record access scopes continue to restrict the records a permission can affect.
- **Approvals:** manage configured approval workflows, requests, stages, and time-limited delegations. The approvals queue remains available in Workspace for individual approvers.
- **Notifications:** configure notification rules, templates and preferences through the installed Notifications, Approvals & Automation area; users retain their personal notification history and delivery preferences in Workspace.
- **Settings:** manage organization-wide ERP settings, branding, module availability, reference data, custom CRM fields, sequences and maintenance notices.
- **Audit:** review identity events, login activity and administrative changes.
- **Backup & Monitoring:** review queue and scheduler health, record backup outcomes, track security incidents and retention controls, and record restore-test results.

## Set up and maintain access

1. In **Organization**, create or choose the operating organization, then maintain its departments, teams, branches, positions and cost centres. Use the people and reporting-line views to check assignments.
2. In **Users & access**, open an existing account or invite a user. Assign organization membership, the appropriate role and record scope. Use **Roles** and **Permissions** to review what the role can do. For movers and leavers, review assignments and access before changing status.
3. Use **Approvals** and **Notifications** to review configured workflows, recipients, stages, rules and templates. Open the identity administration controls for access reviews and approval delegation.
4. Open **Settings** for company details, branding, preferences, modules, lead custom fields, reference-data import and export, numbering, audit history and maintenance controls.
5. Review **Audit** for identity events. Use **Backup & Monitoring** for health events, incident records, retention settings, backup evidence, restore drills and rotation records. Host operators perform backups and restores outside the ERP.

See [System configuration](module-one.md), [User and role administration](module-two.md), [Organization structure](module-three.md), [Workflow automation](module-twenty.md) and [Security and continuity](module-twenty-two.md).

## Commissioning boundaries

Use PHP 8.3 or newer for the ERP runtime and Composer installation.

The supplied decision register marks module ownership, user roles, required data, approval behavior, notifications and integration dependencies for confirmation. The current workflows provide the installed foundation but do not assume those decisions:

- Organization profiles and department structures use the existing organization model; separate multi-entity policy, location hierarchy and department-head approval rules require business decisions.
- User provisioning uses administrator invitation and assignment. Automated HR-driven provisioning and approval-before-provisioning are not enabled.
- Approval workflows are configurable in the installed automation module; each business process must be explicitly configured with its approvers, stages and SLA.
- Notification event recipients and delivery channels depend on each workflow and configured email/SMS services. No unapproved broadcast or employee celebration rules are presumed.
- Integrations expose registry and runtime connection setup but do not install or provision external systems.
- Backup records and monitoring do not create host backups. Actual backup scheduling, storage, restore and alert escalation remain responsibilities of the configured hosting and operations platform.
- Audit pages surface installed identity/admin/security records. They are not a tamper-proof external archive or a substitute for approved retention policy.

Before production rollout, the system owner should approve the administration role matrix, organization ownership model, approval policies, notification recipients/channels, integration owners, audit retention, backup cadence and recovery objectives.
