# Flow Editor + Localization

## What was added

- Admin-editable bot script: prompts, button labels, and validation error text for every
  `conversation_steps` row can now be edited from **WhatsApp → Flow Editor**, gated by a new
  `whatsapp_flow_editor` permission — no code deploy or `whatsapp:seed-flows` re-run needed for
  copy changes.
- Multi-language support for that same content, reusing the app's existing **Languages** admin
  page (`languages` table) as the source of truth for which languages are available — no separate
  WhatsApp-only language list.
- A new `onboarding` flow that asks the customer to choose a language on first contact, and a
  `language` keyword to change it anytime.

## Scope

Only the DB-driven `conversation_steps` content is localizable in this phase — prompts, button
labels, and validation error messages, which make up the large majority of what a customer reads.
**Not localized**: hardcoded PHP strings inside Action classes (vehicle/package list headers, ride
confirmation/status/cancellation text, generic fallback errors like "Sorry, something went
wrong…") and the global keyword shortcuts (`hi`, `menu`, `status`, `cancel`, `language` are matched
in English only). These remain a documented follow-up if full localization is needed later.

## Data model

`conversation_steps` keeps its own `prompt` / `validation_rules.error` /
`action_config.buttons[].title` as the **base/default-language content** (English today). A new
table holds per-language overrides instead of duplicating whole step rows (which would let
wiring/logic drift between languages):

```
conversation_steps (existing)
    └── conversation_step_translations
            conversation_step_id  FK, cascade delete
            language              matches languages.code
            prompt                nullable override
            error_message         nullable override
            buttons               nullable JSON [{id, title}] overrides, matched by id
            unique (conversation_step_id, language)
```

Any null/missing field on a translation row falls back to the step's own base content, so partial
translations (e.g. translate the prompt but not the button labels) are fine. This resolution
happens in `ConversationEngine::resolveStepContent()`, used by `emitCurrentStep()` (prompt +
buttons) and the ask/validate failure path (error message). Button title overrides are matched by
`id` against the base `action_config.buttons` list — ids/order always come from the base step, so
the editor can't add/remove buttons, only relabel them.

## Re-seeding is now non-destructive to translations

`WhatsAppConversationFlowsSeeder` used to `forceDelete()` + recreate every step on each run. Since
translations are foreign-keyed to `conversation_step_id` with cascade delete, that would have
silently wiped all saved translations on every `whatsapp:seed-flows` run (e.g. after any future
deploy that touches the flow seeder). The seeder now **upserts steps by `(flow_id, key)`** via a
shared `applySteps()` helper, keeping step ids — and therefore their translations — stable across
re-seeds. Steps removed from a flow's definition are still hard-deleted (and correctly take their
translations with them).

Note: the seeder remains the source of truth for **base/default-language** content and all
structural wiring (`type`, `action_code`, `next_step_key`, `sort`, `branches`) — re-running
`whatsapp:seed-flows` will reset any base-language prompt/error/button-title edits made via the
Flow Editor back to what's defined in code. Only non-base-language translations persist
independently of the seeder.

## Language selection flow

A new `onboarding` flow runs before `root` for any session that hasn't picked a language yet
(`whatsapp_sessions.language IS NULL` — the column has no default and is only populated once
`WhatsAppSessionService::setLanguage()` runs), and is re-enterable anytime via the `language` /
`lang` keyword. This covers brand-new sessions as well as pre-existing/idle sessions restarting
with `hi`/`menu`/`start` or a detected intent — not just first-ever contact:

1. `ask_language` (action `list_languages`) — queries `languages` where `active=1` and sends a
   WhatsApp **list** message (buttons cap at 3; most installs have 4+ active languages). If 0 or 1
   languages are active, the menu is skipped entirely.
2. `select_language` (ask, button) → `apply_language`.
3. `apply_language` (action `apply_language`) — validates the choice against active languages
   (falls back to `config('whatsapp.session.default_language')` if invalid), persists it on
   `whatsapp_sessions.language` via `WhatsAppSessionService::setLanguage()`, then switches to the
   `root` flow.

`ConversationEngine::handle()`'s global keyword shortcuts (`hi`, `menu`, `status`, `cancel`,
intent detection) are suppressed while a session is on the `onboarding` flow — otherwise a
customer's very first "Hi" message would immediately bounce to `root` and skip language selection
entirely, since "hi" is itself a global shortcut.

If the `onboarding` flow is missing or inactive (e.g. an install that hasn't re-seeded yet),
`WhatsAppSessionService::resolveOrCreate()` falls back to starting new sessions on `root` directly,
and the `language` keyword silently no-ops.

## Admin editor

**WhatsApp → Flow Editor** (`whatsapp_flow_editor` permission):

- Pick a flow (`root` / `taxi` / `parcel` / `onboarding`) to see its steps (key, type, base prompt
  preview). Structural fields are read-only for context.
- "Edit text" opens a panel with a tab per active language. The default-language tab
  (`languages.default_status=1`) edits the step's own `prompt` / `validation_rules.error` /
  `action_config.buttons[].title` directly (`POST /whatsapp/admin/flows/steps/{step}`). Other
  language tabs edit a `ConversationStepTranslation` row (`POST
  /whatsapp/admin/flows/steps/{step}/translations/{language}`); leaving a field blank clears the
  override so it inherits the default-language text.

## Deployment

```bash
php artisan migrate
php artisan whatsapp:seed-flows
```

Then restart queue workers/supervisor, and grant `whatsapp_flow_editor` to whichever admin roles
should manage bot copy (Super Admin gets it automatically via
`WhatsAppPermissionsSeeder`).
