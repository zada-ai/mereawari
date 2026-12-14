# WhatsApp Booking Agent — API / Routes

## Public webhook

| Method | Path | Middleware | Description |
|--------|------|------------|-------------|
| GET | `/api/v1/whatsapp/webhook` | `api` | Meta verify (`hub.mode`, `hub.verify_token`, `hub.challenge`) |
| POST | `/api/v1/whatsapp/webhook` | `api`, `whatsapp_meta_signature` | Inbound events → store + queue `ProcessWhatsAppWebhookJob` |

Named routes: `whatsapp.api.webhook.verify`, `whatsapp.api.webhook.handle`.

## Admin (Inertia + JSON)

Prefix: `/whatsapp/admin`  
Middleware: `web`, `auth:sanctum`, Jetstream session, permissions, and `whatsapp_addon` (except configuration).

| Method | Path | Permission |
|--------|------|------------|
| GET/POST | `/configuration` | `whatsapp_configuration` |
| GET | `/sessions`, `/sessions/list`, `/sessions/{id}` | `whatsapp_sessions` |
| GET | `/conversations`, `/conversations/list`, `/conversations/{id}` | `whatsapp_conversations` |
| GET | `/message-logs`, `/message-logs/list` | `whatsapp_message_logs` |
| GET/POST/DELETE | `/templates`… | `whatsapp_templates` |
| GET | `/reports` | `whatsapp_reports` |

## Jobs

- `ProcessWhatsAppWebhookJob` — parse webhook, session, engine
- `SendWhatsAppMessageJob` — Graph API send (`text`, `buttons`, `list`, `template`, `location_request`, `image`)

## Events

`WhatsAppMessageReceived`, `WhatsAppMessageSent`, `WhatsAppSessionStarted`, `WhatsAppSessionEnded`
