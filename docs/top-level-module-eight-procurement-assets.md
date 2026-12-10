# Top-level Module 8 — Procurement & Assets

Records use the active organization. Menu and form access depend on procurement permissions. RFQs, Comparisons and Supplier Invoices display setup placeholders.

## Navigation

Procurement Dashboard, Suppliers, Requisitions, Approvals, RFQs, Comparisons, Purchase Orders, Goods Receipt, Supplier Invoices, Inventory, Asset Register, Assignments, Maintenance, Transfers & Disposal, and Reports.

## Screen layout

The **Procurement Dashboard** is an oversight screen. It shows summary tiles, purchase order spend by currency, and four queues: requisitions awaiting approval, purchase orders awaiting receipt, stock at or below reorder level, and disposals awaiting approval. Each queue is paged and links to the submenu that owns the records. The dashboard does not collect records; a "Records & setup" panel links to the submenus your role can open.

Records and their forms live in the submenu that owns them:

| Submenu | What you can do there |
| --- | --- |
| Suppliers | Register a supplier with contact and due-diligence notes; review the supplier register. |
| Requisitions | Raise a purchase request; approve or reject someone else's pending request. |
| Approvals | Same decision queue, reached directly from the menu. |
| Purchase Orders | Issue a purchase order from an approved requisition with one or more lines. |
| Goods Receipt | Receive outstanding quantities per order, with discrepancy notes and stock locations. |
| Inventory | Create stock items and locations, record transfers/adjustments, review balances and recent movements. |
| Asset Register | Create the asset category list, register an asset from that list, then update custody/status, schedule maintenance or submit a disposal request per asset. |
| Maintenance | Review service history and mark scheduled work complete. |
| Transfers & Disposal | Approve or reject pending disposal requests (independent approver). |
| Assignments | Assign an asset to an employee; the assignee is emailed the asset details and accepts custody in **My asset custody**. Review custody and acceptance by employee and location. |
| Reports | Review purchasing commitments by currency. |

## Implemented workflows

- Supplier register with contact information, tax number and due-diligence notes.
- Purchase requisitions with justification, needed-by date, estimated amount and an independent approve/reject decision. A requester cannot approve their own requisition.
- Each purchase order uses one approved requisition and one supplier, with one or more order lines.
- Partial and complete goods receipt with discrepancy notes. Receipts for stock items update location balances.
- Inventory item and location setup, controlled adjustments and transfers, and reorder-level visibility.
- Asset registration, current employee/location custody, maintenance scheduling/completion, and independent disposal decisions.
- Asset custody handover with email acknowledgement: assigning an asset emails the assignee every recorded detail (tag, name, category, serial number, location, status, acquisition date, cost, notes, releasing user) plus an in-app notification, and custody stays **Awaiting acceptance** until the assignee signs in and accepts it on **My asset custody**. Reassignment to another employee restarts the handshake; clearing the assignee or approving disposal closes it.
- Organization-scoped purchasing commitment report by currency.
- The four dashboard queues and every submenu register (suppliers, requisitions, purchase orders, goods receipt, stock balances, stock movements, assets, maintenance, disposals) are paged separately, so a long list no longer stops at a hidden row cap. Page size follows **Preferences → Page size**.
- Submitting a submenu form returns you to that same submenu, so routine work stays in one place instead of returning to the dashboard.

## Purchase, receive and assign

1. Register the supplier in **Suppliers**. For goods tracked in stock, create the item and receipt location in **Inventory**.
2. In **Requisitions**, record the need, estimated cost, currency and requested date. Have a different authorized person record the decision from **Approvals**.
3. In **Purchase Orders**, select the approved requisition, choose the supplier and enter order lines. Select stock items on the lines that should update inventory.
4. In **Goods Receipt**, select the order, record what arrived, choose the locations for stock lines and note discrepancies. A partial receipt preserves the outstanding quantities for the next delivery.
5. In **Asset Register**, add a category, then record the equipment and its acquisition details. Use **Assignments** to assign the employee and location. The receiving employee opens **My asset custody** from the notification and accepts custody with an optional condition note.
6. Use **Maintenance** to close completed work. Record transfers by updating location or custody. For a disposal, submit a request against the asset and have an independent reviewer decide it in **Transfers & Disposal**.

For access, movement rules and handover status, see the [Procurement and asset operations guide](module-seventeen.md).

## Workflow boundaries requiring business decisions

The supplied Decision Register marks each feature catalogue as proposed and says to confirm business ownership, required fields, permissions, approval rules, exceptions, reporting/export needs and integrations before build. RFQs, supplier quotation comparisons and supplier invoice matching therefore have navigable pages but remain clearly marked as not enabled until their rules and finance hand-off are agreed. Asset assignments record the current custody handshake (assignee, assignment timestamp, acceptance timestamp and condition note); a full dated assignment history and signed acknowledgement document are still not implemented, and the acceptance email is an ERP notice rather than a signed receipt. Transfers are currently handled by updating asset location/custody, without a separate approval record. The Reports page currently summarizes committed purchase spend only.

## Access

The Procurement role receives the module permissions. The access control screen can grant least-privilege access using `procurement.view`, `procurement.suppliers.manage`, `procurement.requests.create`, `procurement.requests.approve`, `procurement.orders.manage`, `procurement.receipts.manage`, `procurement.inventory.manage`, `procurement.assets.manage`, `procurement.disposals.approve`, and `procurement.reports.view`.

All lists are scoped to the signed-in user's active organization. Validate schema changes locally before deployment; do not copy local `.env` secrets to production.
