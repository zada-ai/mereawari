# WhatsApp: Post-ride rating

Right after a ride booked via WhatsApp is marked completed, the customer is asked to rate the driver 1-5 stars.

## Flow

1. `DriverEndRequestController` calls `WhatsAppRideNotifier::notify($ride, 'completed')` as it already does for the other ride-lifecycle events.
2. The notifier queues the usual completion + invoice message, then — if the ride is bound to a WhatsApp session — switches that session into the `rating` flow and immediately sends the first prompt as a follow-up message.
3. `rating` flow steps:
   - `ask_rating` (action `prompt_rating`) — sends a WhatsApp **list** message with 5 rows (⭐ 1 — Poor … ⭐⭐⭐⭐⭐ 5 — Excellent). A list is used instead of buttons because WhatsApp button messages cap at 3 options.
   - `select_rating` (ask) — captures the tapped row id.
   - `submit_rating` (action `submit_rating`) — records the rating and ends the session.

## Data

No new tables — ratings are written to the existing `request_ratings` table (the same one the mobile app's post-trip rating screen uses), and the driver's aggregate `rating` / `rating_total` / `no_of_ratings` on `users` is updated the same way `RatingsController::rateRequest()` does it. The WhatsApp action reimplements that logic without `auth()` (this runs inside a queued job, not an authenticated HTTP request) and guards against double-rating via the ride's existing `user_rated` flag.

The customer is always the rater and the driver the ratee — WhatsApp has no path for a driver to rate a customer.

## Edge cases

- No WhatsApp session bound to the ride (e.g. it was booked via the app, or the session's `active_request_id` has since moved to a newer booking) → no rating prompt is sent; the completion message still goes out.
- Ride already rated (`user_rated = true`, e.g. a duplicate `completed` event) → short "thanks anyway" reply, nothing written.
- No driver assigned to the ride → same short-circuit as above.
- Reply isn't 1-5 → re-prompts with the same list.
