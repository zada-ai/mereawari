# WhatsApp: Live agent handoff

An admin with the `whatsapp_conversations` permission can take over an in-progress WhatsApp conversation from the bot and reply as a human, then hand it back.

## Using it

1. Open **WhatsApp → Conversations** and click into a session.
2. Click **Take over**. The session's status flips to `human_handoff`; the bot stops responding to that customer's messages (they're still stored and shown live in the timeline).
3. A reply box appears. Messages sent from it go straight to the customer's WhatsApp and are tagged **Agent** in the timeline (bot replies are tagged **Bot**).
4. Click **Resume bot** when done. The customer continues exactly where they left off — their current flow/step is left untouched, they are not bounced back to the main menu.

The page polls every 5 seconds while open, so inbound messages (and a status change made from elsewhere) show up without a manual refresh.

## How it works

- `whatsapp_sessions.status` already had a reserved `human_handoff` value; this feature is what actually sets and acts on it. Two new columns, `handoff_agent_id` and `handoff_started_at`, record who took over and when (both cleared on resume).
- `ProcessWhatsAppWebhookJob` always stores the inbound message and event, but skips the `ConversationEngine::handle()` call while the session is in `human_handoff` — so the bot and a human agent never answer the same message.
- Outbound agent replies go through the same `SendWhatsAppMessageJob` → `WhatsAppMessageService::sendText()` path as bot messages, with `is_agent = true` and `agent_id` set on the stored `whatsapp_messages` row.
- An agent can only reply once the session is in `human_handoff` (enforced server-side) — take over first.

## Routes (all under the existing `whatsapp_conversations` permission)

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/whatsapp/admin/conversations/{id}/messages` | Poll for new messages + current status |
| POST | `/whatsapp/admin/conversations/{id}/takeover` | Switch session to `human_handoff` |
| POST | `/whatsapp/admin/conversations/{id}/resume` | Switch session back to `open`, hand back to the bot |
| POST | `/whatsapp/admin/conversations/{id}/reply` | Send a manual text reply (requires `human_handoff`) |
