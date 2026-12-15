# WhatsApp Booking Agent — Database

## ERD (logical)

```
whatsapp_accounts
    ├── whatsapp_sessions
    │       ├── whatsapp_messages
    │       ├── conversation_variables
    │       └── conversation_logs
    └── whatsapp_messages

conversation_flows
    └── conversation_steps
            └── conversation_step_translations

whatsapp_templates (standalone)
```

## Tables

### `whatsapp_accounts`
Encrypted: `access_token`, `app_secret`, `verify_token`  
Fields: `business_account_id`, `phone_number_id`, `display_phone_number`, `mode` (`test`/`production`), `is_active`

### `whatsapp_sessions`
`phone`, `user_id`, `language`, `status` (`open`/`idle`/`closed`/`human_handoff`), `current_flow_id`, `current_step_id`, timestamps

### `whatsapp_messages`
`direction`, `type`, `wamid` (unique), `payload` JSON, `status`, `error`

### `whatsapp_templates`
`name`+`language` unique, `body`, `components` JSON, `status`

### `conversation_flows` / `conversation_steps`
Flow `code` (`root`, `taxi`, `delivery`, `onboarding`) + versioned steps with `type`, `prompt`, `validation_rules`, `action_code`, `branches`. `prompt`/`validation_rules.error`/`action_config.buttons[].title` are the base/default-language content; admin-editable via **WhatsApp → Flow Editor**.

### `conversation_step_translations`
Per-language overrides for a step's `prompt`/`error_message`/`buttons` (title only, matched by id). `conversation_step_id`+`language` unique, cascades on step delete. Null fields fall back to the base step content — see [LOCALIZATION.md](LOCALIZATION.md).

### `conversation_variables`
Per-session `key` → JSON `value`

### `conversation_logs`
`level`, `event`, `context` JSON

## Setting flag

`settings.name = whatsapp-addon` (`0`/`1`), category `whatsapp_settings`
