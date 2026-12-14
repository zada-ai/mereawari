# Driver app — food delivery integration (Phase 2)

Backend APIs are ready in this repo. Wire the **driver mobile app** (separate repo) as follows.

## Profile / opt-in

Driver profile (`GET` account / driver-profile) now includes when the Food Delivery module is enabled:

- `accepts_food_delivery` — current toggle value
- `food_delivery_eligible` — vehicle type allowed for food
- `food_show_on_driver_app` — master switch from admin settings

Dedicated endpoints (auth: `sanctum` driver):

| Method | Path | Purpose |
|--------|------|---------|
| `GET` | `/api/v1/food/driver/settings` | Same flags as profile |
| `POST` | `/api/v1/food/driver/accept-food-delivery` | Body: `{ "accepts_food_delivery": true/false }` |

Show the settings switch only when `food_show_on_driver_app` and `food_delivery_eligible` are true.

## Trips

Food orders create `requests` rows with `transport_type = food` and `food_order_id` set.

Trip list/detail transformers include `food_delivery` when `transport_type === 'food'`:

- Store pickup (name, address, phone, coordinates)
- Customer drop
- Order items summary
- Order OTP

Enriched detail endpoint:

| Method | Path |
|--------|------|
| `GET` | `/api/v1/food/driver/trips/{requestId}` |

Reuse existing trip state APIs (`respond`, `arrived`, `started`, `end`). For food:

1. Navigate to **store** first (`pick_*` on request place).
2. After pickup, navigate to **customer** (`drop_*`).
3. Show order OTP at handoff.

`includeOnTripRequest` treats `transport_type=food` like delivery for active-trip detection when driver has arrived at pickup.

## Push notifications

Handle food-specific payloads when store marks order ready (existing trip offer flow via Firebase `request-meta`).

## Out of scope in this repo

Trip list UI, map routing, and settings screen layout live in the driver app codebase.
