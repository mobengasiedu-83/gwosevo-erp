# Top-level Module 4: Commercial & Sales

This top-level module combines the sales pipeline, quotations, commercial pricing, contract lifecycle, customer onboarding, renewals, campaigns and commercial reporting. The sidebar shows these destinations in order:

1. Commercial Dashboard
2. Opportunities
3. Pipeline
4. Targets
5. Quotations
6. Contracts
7. Onboarding
8. Renewals
9. Service Catalogue
10. Price Lists
11. Discounts
12. Commercial Reports

## Workflows

- **Dashboard:** organization and access-scoped open opportunity value, weighted forecast, pending quote approvals, active contracts, upcoming renewals, current targets and campaign count where the user is authorized.
- **Opportunities and pipeline:** create and manage opportunities, review the opportunity list, view the stage board, track activities and request/record discount approval under the existing sales workflow.
- **Targets and service catalogue:** manage sales targets, pipeline stages, service lines and packages using the established sales module.
- **Price lists:** Sales proposes dated price lists with a currency and itemized service/pricing information. Finance or another authorized reviewer approves or rejects; the requester cannot approve their own proposal. Submission and decision are audited. Approved items are selectable on quotations only while the list is effective, and the quote currency must match. A quote line retains its price-list-item reference for traceability.
- **Quotations:** versioned quotes can be submitted for independent approval. Approved quotations can progress to contracts under the existing contract workflow.
- **Discounts:** a dedicated queue surfaces pending opportunity and quote discount approvals. Existing approval rules remain in force.
- **Contracts, onboarding and renewals:** contracts retain private signed-document handling and activation requirements. Dedicated queues show contracts with open onboarding actions and active contracts with renewal dates.
- **Campaigns:** campaign planning now lives in the **Marketing & Digital Analytics** group as **Marketing Dashboard**. Delivery remains subject to its configured integrations and permissions.
- **Reports:** the existing organization-scoped commercial forecast and export remain available.

## Take a deal from opportunity to renewal

1. Open **Opportunities** and create a deal or open the one created by CRM conversion. Record the owner, sales stage, value, currency, expected close date and next activity. Use **Pipeline** to review open work by stage.
2. Use **Service Catalogue** to maintain service lines, packages and the sales stages. In **Price Lists**, propose a currency and effective period with itemised prices. A different authorized reviewer decides on the proposal.
3. Create a quotation for the opportunity, select current approved pricing where applicable, and add the remaining pricing lines and justification. Submit the draft for review. Use **Discounts** for the applicable approval queue and create a new quote version when revising a decided quote.
4. Create a contract draft from the approved quotation. Set dates, SLA and deliverables and upload the signed document before activation. Use **Onboarding** to assign checklist items and mark what the client can see. Submit the handover when the checklist is ready and have the receiving approver accept it.
5. Review **Renewals** and, where appropriate, open the contract and create a renewal opportunity. Use **Targets** and **Commercial Reports** to review forecast, performance and attainment for your permitted scope.

When validation returns you to a quotation or price-list proposal, the submitted rows remain in the form. After correcting the validation errors, use **Add line** or **Add item** to add rows before resubmitting.

The quotation subtotal is limited to 9,999,999,999,999.99 in the selected currency. If the form flags the subtotal, reduce the quantities or unit prices before saving.

See [Sales pipeline and approvals](module-five.md) and [Quotation, contract and portal procedures](module-six.md).

## Permissions and setup

`IdentitySeeder` registers `commercial.view`, `commercial.prices.manage`, `commercial.prices.approve` and `commercial.discounts.view`. Sales roles can propose price lists; Finance can review them. Administrators retain the full permission set. After updating, apply the additive migration and reseed built-in role grants:

```bash
php artisan migrate --force
php artisan db:seed --class=IdentitySeeder --force
```

No price list, service price, tax rate, discount threshold or campaign content is fabricated by migration or seeding. The exact pricing governance and discount thresholds remain organization decisions; existing approval behavior is retained until those policies are configured.

## Current scope limits

Use **Marketing & Digital Analytics → Campaigns** for campaign planning. Price lists are currency-aware and effective-dated, but the application does not calculate taxes or infer discount limits. Renewals are shown from contract dates and existing notifications; renewal terms require user review.
