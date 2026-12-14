# WhatsApp: Message templates

## Why templates exist

Meta only allows free-form text/interactive messages (what every conversation flow, ride status update, and rating prompt in this addon sends) while the customer is inside the **24-hour customer service window** — i.e. they messaged the business number within the last 24 hours. Outside that window, Meta rejects free-form sends (error `131047`) and requires a pre-approved **template** message instead.

Every ride-lifecycle notification in this addon goes through [`WhatsAppRideNotifier`](../../modules/WhatsApp/Services/WhatsAppRideNotifier.php). Since a ride's whole lifecycle (accept → arrive → start → complete) usually happens within minutes to a few hours of booking, this window rarely actually closes — but for a stale/abandoned session, a delayed driver-side action, or a ride booked through the app by a customer whose last WhatsApp message was over a day ago, it can.

## What syncing does

**Templates → Sync from Meta** pulls the WABA's real templates (name, language, category, approval status, body) from the Graph API and upserts them into the local `whatsapp_templates` table by (name, language). This is what makes the **Status** column meaningful — it now reflects Meta's actual approval state (`approved` / `pending` / `rejected` / `paused` / etc.) instead of whatever an admin typed manually.

Creating a template through this page still only writes a local row — it does **not** submit anything to Meta for approval. You still create and get templates approved in Meta Business Manager (WhatsApp Manager) as normal, then sync to pull them in (or add a matching local row manually while waiting on approval).

## Wiring a template to a ride event

Set **Used for event** on an approved template to one of the ride-lifecycle event keys (`accepted`, `driver_started`, `arrived`, `trip_started`, `completed`, `invoice`, `payment_received`, `cancelled_by_driver`, `cancelled_by_user`, `no_driver` — same events `WhatsAppRideNotifier` already sends for in-window). When that event fires for a customer whose session window has closed, the notifier looks up an `approved` template tagged with that event (preferring one matching the customer's session language, falling back to any language) and sends it instead of the usual text message.

If no matching approved template exists, the notification is skipped and logged as a warning (`whatsapp` log channel) — sending anyway would just fail against Meta.

**Required variable convention** — every event-tagged template's body must be authored in Meta with exactly 3 numbered variables, in this order:

| Variable | Value |
|----------|-------|
| `{{1}}` | Ride/delivery number |
| `{{2}}` | Driver name (or `-` if none assigned) |
| `{{3}}` | Track link (most events) or invoice/download link (`completed`, `invoice`, `payment_received`) |

Example approved template body: `Update on your ride {{1}}: your driver {{2}} is on the way. Track: {{3}}`

## What's still manual

- Submitting a new template to Meta for approval (not built — use Meta Business Manager directly, then sync).
- Anything outside the 3-fixed-variable convention (headers, buttons, media templates) isn't supported by the notifier's auto-send path.
