# Module 17 — Procurement, Assets & Inventory

**Status:** Installed locally · **Menu:** Operations & Projects → Procurement, assets & inventory

This module maintains an organization-scoped supplier register, purchase request approvals, purchase orders, goods receipts, stock balances and movements, and asset custody, maintenance and disposal records.

## Purchasing workflow

Each step is recorded in its own Procurement &amp; Assets submenu; the dashboard only shows what needs attention.

1. **Suppliers** — register suppliers and retain due-diligence notes.
2. **Requisitions** — submit a purchase request with its business need, department (chosen from the organization's active departments), required date, currency and estimate.
3. **Requisitions / Approvals** — a different authorized user approves or rejects the request. The requester cannot approve their own request.
4. **Purchase Orders** — create a purchase order from an approved request and select an active supplier.
5. **Goods Receipt** — receive deliveries against outstanding order quantities. Record partial receipts and discrepancy notes. For stock items, choose the destination location; accepted quantities update the stock balance.

Purchase orders and receipts support multiple lines, partial deliveries and discrepancy notes. Supplier quotation comparison, budget enforcement, invoice generation and external supplier communications are not included.

## Dashboard

The Procurement Dashboard lists the approval queue, the purchase orders still awaiting delivery, stock balances at or below their reorder level, and disposal requests waiting for a decision. Each list is paged and links to the submenu that owns the records, and the spend summary groups committed purchase order totals by currency.

## Inventory

Create stock items (SKU, unit and reorder level) and active storage locations in the **Inventory** submenu. Stock is added through receipts or positive adjustments. Transfers require distinct source and destination locations. Adjustments add stock when only a destination is selected and remove stock when only a source is selected. The system rejects a movement that would make a location balance negative. Movement records include timestamp, user, reason and reference.

The submenu lists balances, highlights balances at or below the item reorder level, and pages recent movements separately. This module does not include barcode scanning or physical stocktaking.

## Asset register

Register equipment in the **Asset Register** submenu with its tag, serial number, acquisition details, cost, location and assignee. Asset categories are maintained on the same screen: add each category once ("IT equipment", "Vehicles", …) and it becomes a choice in the register form; registering an asset with a category that is not on the list is rejected, so classification stays consistent. Update custody when an employee or location changes. The **Assignments** submenu offers the same handover directly: choose the asset, the employee, an optional location and the resulting status; blank location or notes keep the values already on the asset, and disposed assets cannot be reassigned.

A handover is a two-step handshake. Whenever custody moves to a different employee (from **Assignments**, from the asset row in **Asset Register**, or by registering an asset that already has an assignee), the system emails the assignee the asset tag, name, category, serial number, location, status, acquisition date, cost, notes and who released it, and raises an in-app notification. The email links to **My asset custody** (`/procurement/custody`), a personal page where the assignee reviews the details, records an optional condition note and clicks **Accept custody**. Until then the asset shows **Awaiting acceptance** in both the assignments register and the asset row; afterwards it shows the acceptance date. Only the current assignee can accept — the acceptance page needs no procurement permission, but it is scoped to that person's organization. Reassigning the same asset to someone else restarts the handshake and clears the previous note; clearing the assignee resets the handover state. Custody recorded before this handshake was introduced is treated as already confirmed, so only new handovers await acceptance.

Schedule maintenance from the same asset row and mark completed work under **Maintenance**; the asset returns to assigned or available status. Submit a disposal request from the asset row and record the independent decision under **Transfers & Disposal**. The requester cannot approve their own disposal; approved disposal marks the asset disposed, clears its assignee and closes the handover.

## Access

The `Procurement` role receives the module's permissions. Use the access control screen to grant only the actions each person needs:

- `procurement.view` — view the module overview and records.
- `procurement.suppliers.manage` — register suppliers and record due diligence.
- `procurement.requests.create` / `procurement.requests.approve` — submit requests / decide requests.
- `procurement.orders.manage` — issue purchase orders.
- `procurement.receipts.manage` — record deliveries.
- `procurement.inventory.manage` — maintain stock items, locations and movements.
- `procurement.assets.manage` — maintain the asset category list, register assets, update custody, schedule maintenance and request disposal. Custody acceptance by the assignee is self-service and needs no procurement permission.

Mail delivery uses the organization's configured mailer; when email is not configured the assignee still receives the in-app notification with the same details and acceptance link.
- `procurement.disposals.approve` — independently approve or reject disposal.
- `procurement.reports.view` — reserved for reporting access as reports expand.

Administrator has all module permissions. All records and reference sequences are scoped to the active organization.

## Commissioning boundaries

This is an operational register, not a general ledger or fixed-asset depreciation system. It does not compare supplier quotations, enforce budgets, post invoices to Finance, run stocktakes, scan barcodes, provide a vendor portal or send supplier communications. Set approval thresholds, review role assignments and define physical receiving, custody and stock-count procedures before production use.
