# WhatsApp Booking Agent — User Manual

## What the bot does

- Connects Meta WhatsApp Cloud API
- Receives customer messages via webhook
- Runs a dynamic conversation engine (language onboarding → root → taxi / delivery)
- Books **taxi** rides (Normal + Rental, with Schedule Later)
- Books **delivery** rides (Normal + Rental, with goods type/quantity, Schedule Later)
- Asks the customer to rate their driver 1-5 stars right after a ride completes — see [RATINGS.md](RATINGS.md)
- Stores sessions, messages, variables, and logs
- Admin UI for configuration, sessions, conversations (with live agent takeover), message logs, templates, Flow Editor, and reports

## Configuration

1. Go to **WhatsApp → Configuration**
2. Enable the addon
3. Enter Meta credentials (token / secrets are masked after save)
4. Copy the webhook URL into Meta Developer Console
5. Mark **Account Active** so webhooks are processed

## Testing the bot

1. Message the WhatsApp business number
2. On first contact, choose a language from the list (skipped if only one language is active)
3. Expect a welcome + **Taxi** / **Delivery** buttons (or type `taxi` / `delivery`)
4. Follow the prompts for your chosen service
5. Reply `status` to track an active ride, `cancel` to cancel, `menu` or `hi` to restart, or `language` to change language

### Taxi flow

See [PHASE2_TAXI.md](PHASE2_TAXI.md) for the full taxi booking steps.

### Delivery flow

See [PHASE3_DELIVERY.md](PHASE3_DELIVERY.md) for the full delivery booking steps (includes goods type and quantity).

## Admin pages

| Page | Purpose |
|------|---------|
| Configuration | Enable addon, credentials, webhook URL |
| Sessions | Open sessions, status, linked user, variables |
| Conversations | Message timeline per session, plus **Take over** to reply as a human agent — see [LIVE_AGENT.md](LIVE_AGENT.md) |
| Message Logs | All inbound/outbound + errors |
| Templates | Sync approved templates from Meta; tie one to a ride event for out-of-window notifications — see [TEMPLATES.md](TEMPLATES.md) |
| Reports | Sessions, messages, bookings (taxi/delivery), handoffs, and average driver rating by date range |
| Flow Editor | Edit bot prompts/button labels/error text per language — see [LOCALIZATION.md](LOCALIZATION.md) |

## Troubleshooting

- **No reply:** ensure queue worker is running and account is active
- **Webhook 403:** App Secret mismatch (`X-Hub-Signature-256`)
- **Verify fails:** Verify Token mismatch on GET challenge
- **Menu missing:** run `php artisan whatsapp:install` and refresh admin session (permissions)
- **Delivery/Taxi services missing:** ensure `mobile_app_settings` has the service active for the transport type; re-seed with `php artisan whatsapp:seed-flows`
