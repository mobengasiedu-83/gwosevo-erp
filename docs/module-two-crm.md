# Top-Level Module 2 — CRM & Customer Management

**Status:** Implemented locally. This menu group consolidates the CRM and lead workflow pages. The older sequential feature catalogue calls the lead workflow Module 04; that existing numbering is retained as a requirements cross-reference.

## Menu and capabilities

| Menu item | What it provides |
| --- | --- |
| CRM Dashboard | Scoped lead totals, status counts, source distribution, recent leads and upcoming follow-ups |
| Leads | Capture, search, assignment, duplicate review, status, import and lead profile |
| Accounts | Organization accounts, primary contact details, owner and linked contacts |
| Contacts | People linked to accounts, contact channel preference and email/SMS opt-in indicators |
| Lead Sources | Built-in and organization-defined acquisition sources with usage counts |
| Qualification | Qualification work queue, score, budget, authority, need and timeline fields on the lead profile |
| Interactions | Calls, emails, meetings, notes and tasks linked to a lead |
| Follow-ups | Upcoming and overdue lead follow-ups |
| Segmentation | Save and revisit lead filters by status, source and industry |
| Conversion | Qualified and converted leads; conversion creates an account, contact and opportunity |
| CRM Reports | Scoped reports for source, status, ownership, ageing and conversion, with CSV export where permitted |

## Work a lead from intake to handover

![Lead workflow from capture through qualification and conversion](https://erp.gwosevo.com/images/user-manual/lead-flow.svg)

1. Open **Leads → Capture lead**. Enter the available contact and company details, select the lead source and save. Open **Import CSV** for a batch. Use the supported column names and review the preview for invalid rows. Commit the valid rows, then review possible duplicate flags on the imported leads.
2. On the lead profile, check possible duplicates and confirm the owner. Review **Assignment rules** from the Leads list if incoming leads need routing by source or other supported criteria.
3. Record the latest call, email, meeting, note or task on the lead. Give follow-ups a due date, then use **Follow-ups** to review urgent or overdue work and complete recorded activities.
4. Use **Qualification** to find the next leads to review. Record budget, authority, need and timeline where known. Find the qualified lead in **Conversion** and open its profile to create or reuse an account and create the linked contact and opportunity. Open the resulting opportunity in **Commercial & Sales** to progress the deal.
5. Use **Accounts** to maintain company details and ownership and **Contacts** to maintain linked people and channel preferences. Use **Segmentation** to save a reusable set of lead filters. The saved view evaluates current records.
6. Open **CRM Reports** for scoped source, status, ageing and conversion figures. Separate export permission is required for CSV.

For record states, duplicate handling, imports and website intake, see the [Lead management guide](module-four.md) and [CRM chapter](user-guide/README.md#module-04--crm-and-lead-management).

## Access and data boundaries

The CRM menu is visible to users with `leads.view`. Lead rows, dashboard totals, interactions, and reports use the existing CRM data-scope policy. Account and contact records are limited to the active organization; for own/team/department scopes, users see records they created plus records linked to leads in their permitted lead scope. Creating leads, accounts, contacts or saved segments requires lead creation access. Only superadmins and users with `leads.rules.manage` may add organization lead sources.

Contacts record channel preference plus email/SMS opt-in state. These fields are consent indicators for staff and do not themselves send messages. SMS sending still follows the SMS module's consent checks.

## Apply locally

From the ERP project directory:

```sh
php artisan migrate --path=database/migrations/2026_10_20_290000_complete_top_level_crm_module.php
php artisan optimize:clear
```

The migration adds account ownership, contact preferences, organization-scoped lead sources and saved segments. Existing lead sources and CRM records are retained. Give CRM users `leads.view`; add `leads.create`, `leads.update`, `leads.assign`, `leads.qualify`, `leads.convert`, `leads.reports.view`, `leads.export` and `leads.rules.manage` only to the roles that need those actions. The Administrator role has full access under the application's superadmin behavior.
