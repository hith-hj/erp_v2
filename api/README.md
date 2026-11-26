# Tenant app APIs

Import the three Postman collections in [collections](collections/). Point `central_url` at the central HTTPS host and set `api_base_url` from the tenant dashboard QR code.

For an existing installation, run `php artisan tenant:migrate-primary` and `php artisan tenant:migrate-operational` before granting app access. Central admins can grant access during tenant creation or under **App access** on the tenant's central detail page.

## Setup and sign-in

Configure the central origin in the mobile app build. Send the scanned URL and the app's own channel to `POST /api/v1/app-setup/verify` on that origin. Only use the returned `api_base_url` after a successful verification. Use standard HTTPS certificate and hostname verification and keep credential-bearing requests on that origin. The dashboard QR contains the API URL only.

Sign in at `POST {api_base_url}/session`. Use the returned `access_token` as a bearer token for that app and tenant. The token expires after 12 hours. `DELETE {api_base_url}/session` revokes the current token. Operational requests use the tenant's selected operational database and require its database grant.

## Invoices and sales app

Admin reads trade documents with the corresponding web permissions. Sales reads its own sales and creates a **saved/posted sale** through POST /sales/documents. Creation and stock/bill posting are atomic; failure leaves no draft. Posting creates an outstanding bill, not a cash payment. The server forces kind=sale and source=sales-app. Supply decimal quantities and prices as strings. Reuse the same request_key and payload on retry; altered data with an existing key returns 422. Sales requires sale-create, sale-save and stock-withdrawal permissions (shared document grants or scoped sale grants).

GET /sales/catalogue?inventory_id=...&search=... returns bounded material choices, units/conversion rates, default-unit availability, price cards when permitted, partners, inventories and currencies. Repeat the GET to refresh quantities; posting always rechecks stock under locks. Settlement remains separate.

All new invoices expose source: system, sales-app, or customer-request. Existing invoices have unknown; history is not guessed. Web/admin/sales lists accept source as a filter. Clients cannot set it.

## Customer requests and review

Customers uses **/requests**, independently of invoices. /customers/documents is retired. The tenant administrator sets the partner link under the user's Customers app action. The user needs a grant for the selected database.

POST /customers/requests accepts request_key, optional reference/note, and 1–100 lines {material_id, unit_id?, quantity}. The linked partner and default active inventory come from the server. A missing unit selects the material's default. Customer price/currency/partner fields are ignored. GET /customers/requests?status=submitted|accepted|rejected and GET /customers/requests/{id} return only the authenticated user's requests for the current partner link. No monetary fields are returned at any status.

Request fields include id, status, reference, note, partner_id, inventory_id, trade_document_id (null until accepted), rejection_reason, reviewed_at, created_by_user_id, creation/update timestamps and lines {id, material_id, unit_id, quantity}. Submitting does not reserve/deduct stock and creates no invoice or bill. Submitted requests cannot be edited/deleted through this API.

Reviewers use the web Customer requests page or admin API GET /admin/requests, GET /admin/requests/{id}, POST /admin/requests/{id}/review. All require customer-orders.review and database access. Acceptance additionally requires sale-create/save and stock-withdrawal permissions. Accept payload:

```json
{"decision":"accept","currency_id":"<ULID>","lines":[{"id":"<request-line-ULID>","unit_price":"25"}]}
```

Price every original line exactly once. price_card_id may replace unit_price with active material/unit/currency checks and material-prices.view permission. Material, quantity, unit, partner and inventory come from the locked request. A posted sale with source=customer-request and a unique request/invoice link is created. Identical acceptance retries return the existing link; changed decisions return 422. Stock failure rolls back the invoice, bill, movements, acceptance state and acceptance event. Reject with {"decision":"reject","reason":"..."}; rejection has no financial effect or rejection notification.

This changes the development API contract: customer apps must switch to /requests; sales apps must handle saved responses and posting errors. No mobile app source is present here. The migration moves identifiable old unpriced drafts to requests, preserving IDs, quantities and received-notification links, and archives only their former draft representation. Posted invoice snapshots are unchanged. Read migrated requests by preserved ID; old bridge payload fingerprints are retained, so do not blindly resubmit old draft payloads. Back up the database before applying; reverting this data split requires restoring that backup.

## Customer catalogue and material price cards

Customers see active materials with configured units regardless of whether a price card exists. `GET {api_base_url}/catalogue?search=...` returns `defaults.inventory` and paginated products with unit IDs, names and codes. It returns no unit prices or currency defaults. Customer request creation, detail and list responses omit unit prices, totals, discounts and currency-rate data.

Customer requests contain no placeholder monetary fields; administration supplies prices upon acceptance.

Staff manage independent, freely named cards under Materials → material → Price cards. Each card has a price, currency, unit and active state. Viewing requires materials.view and material-prices.view; creating/updating/archiving requires the corresponding material-prices operation. Book management uses material-books permissions and material membership additionally requires materials.update. The admin defaults include both resource wildcards; use tenant:sync-permissions for existing installations.

Sales invoice lines accept optional price_card_id. A card must be active and match material, unit and invoice currency; the server uses the card price rather than trusting the supplied price. Without a card, unit_price is required. Invoice prices and conversions remain snapshots, unaffected by later card changes. Old customer unit prices are copied to cards by the stage-four operational migration; old invoice snapshots are never rewritten.

The Admin catalogue currently exposes materials, material units, inventories, balances, stock movements, cashiers, cash postings, recipes, production runs, budgets, currencies, partners, units, partner types, and expense categories. It also offers accounting activity, cash ledger, material statistics, and per-material inventory distribution.

Accounting allocations accept material_id and expense_id directly. Material cost accounts and account-type catalogue endpoints have been removed; no compatibility aliases are provided.

Accounting report entries include contributor_name for capital postings. Historical entries without attribution remain null. Capital batching is currently a tenant web workflow.

## Internal notifications

Each app channel provides GET /notifications?filter=all|unread, PATCH /notifications/{id}/read, and PATCH /notifications/read-all on its existing operational API base. Responses are private/no-store and contain a paginated notifications collection and unreadCount. An item includes id, kind, subject_id, translated title, read_at, created_at and an optional relative URL. Only the authenticated recipient in the selected operational database is visible. Customer tokens see customer-audience items only, even if that account is also a reviewer. Staff items require current customer-orders.review permission; customer items require the current customer-account link and original creator identity. No monetary fields are included.

The web inbox is available from the bell and Notifications navigation entry. Unread counts refer to the selected/open operational database and refresh on page navigation or inbox actions; no push, email or live polling is enabled. Read state is personal metadata and remains usable while financial writes are unavailable.

Customer submission records a durable customer-request.received event in the request transaction and notifies active reviewers with database access after commit. Acceptance records customer-request.accepted in the same financial transaction and notifies the original customer, subject to the current partner link and database grant. Both use the independent request ID as subject_id; customer links resolve to /requests/{id}, reviewer links to the review screen. Duplicate submissions, decisions and delivery retries do not duplicate inbox records.

Delivery failure leaves a pending event and queues DeliverInboxEvent on the central inbox-delivery connection/queue (five attempts, bounded backoff). Run php artisan queue:work inbox-delivery --queue=inbox-delivery for that retry worker. If enqueueing is unavailable or retries are exhausted, use php artisan inbox:retry --tenant=<tenant-ulid> [--database=<operational-ulid>]. This retries notification delivery only, never the business transaction. No new worker or scheduler is started by the code change. TenantAwareQueue restores/clears worker scope, and delivery independently checks captured IDs against active registry records and actual connection configuration. Notification transport/inbox records are intentionally not copied into new business databases.

## Personal note reminders

The internal web UI provides /notes for the signed-in user's private notes in the selected operational database. Notes use a workspace-local calendar reminder_date, active/completed/cancelled status and versioned owner-only edits. They are not customer requests and have no financial effect. No notes CRUD mobile API is introduced in this phase.

Staff notification APIs may include kind=note.reminder with audience=personal. Only the owner can list/count/read these items; customer-channel tokens exclude them. Titles are generic and no note body/date is copied into the notification event or shared audit. Web links point to the owner-only note screen. Superseded, completed and cancelled reminders are hidden. Existing customer-request event behavior is unchanged.

Run operational migrations before enabling this UI. Laravel Scheduler executes notes:remind every minute. composer dev now starts schedule:work; production should invoke schedule:run every minute. Missed dates catch up once per date revision; changing only note text never repeats a reminder. Pending delivery is retried by the next scan as well as the inbox retry queue. Standalone manual scan: php artisan notes:remind --tenant=<ULID> [--database=<ULID>]. Notes are excluded from business database copies.

Notes UI update: internal web notes are managed from the top-bar Tools → Notes modal, using owner-scoped JSON endpoints. Records require name, description and reminder_date for save; optimistic version is required on update. There is no standalone notes page or mobile CRUD API. Reminder deep links open the same modal.
