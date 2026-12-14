# Firebase Realtime Database: authenticated rules

**Never publish open rules** (`".read": true, ".write": true`). Anyone who knows your database URL could then read
every live driver location and every ride, and overwrite or delete any of them.

The complete rules are in [`public/push-configurations/firebase-realtime.rules.json`](../public/push-configurations/firebase-realtime.rules.json).

## How access works

Every client signs in to Firebase with a **custom token issued by this server**, and the rules decide from the
token's claims (which only the server can set):

| Client | Gets the token from | Claims |
|---|---|---|
| User (rider) app | `POST /api/v1/firebase/token` (Sanctum login token) | `rider_id`, `account_id`, `role`, `staff=false` |
| Driver app | same | `driver_id`, `driver_key` (`driver_<id>`), `account_id`; fleet owners also `owner_id` |
| Admin / dispatcher / agent / franchise web panels | `GET /firebase/token` (session) | `staff=true`, `account_id`, `role` |
| Food store portal | existing store endpoints | `store_id` |

The server itself uses the Admin SDK, which ignores the rules.

## What the rules allow

| Node | Read | Write |
|---|---|---|
| `drivers` | any signed-in app user or staff (nearby-cars map, fleet list) | a driver writes only `drivers/driver_<own id>`; staff |
| `requests/{id}` | the ride's rider, assigned driver, the driver's fleet owner, staff | the same; `user_id`, `driver_id`, `owner_id` can only be set by the server |
| `request-meta` | a driver listing offers addressed to them (`orderByChild('driver_id').equalTo(own id)`); the rider's own offer; staff | server only |
| `bid-meta` | drivers (open bids by geohash); the ride's rider; staff | the rider of that ride; each driver only `bid-meta/{id}/drivers/driver_<own id>` |
| `SOS` | staff | the ride's rider or driver |
| `conversation` | the conversation's owner account; staff | server only |
| `peak-zones` | signed-in app users | server only |
| `admin-notification` | staff | staff |
| `users`, `owners`, `franchise_owners`, `*_version`, `*_package_name`, `*_bundle_id` | staff | server only |
| `call_FB_OTP` | everyone (a boolean switch read before login) | server only |
| `food-store-*` | the store whose `store_id` matches | server only |

Everything else is denied.

## Rolling out (order matters)

The apps and panels must be signed in **before** the rules are published, otherwise they stop working.

1. Deploy this backend and run `php artisan migrate`.
2. Run once: `php artisan firebase:backfill-participants` (writes `driver_id` / `owner_id` onto rides already in progress and `account_id` onto open support conversations).
3. Release the new **user app** and **driver app** builds (they call `api/v1/firebase/token` after login and at start-up)
   and rebuild the web front-end (`npm run build`; the panel layout signs in before the pages load).
4. Wait until old app builds are no longer in use (or force an update).
5. Firebase console > Realtime Database > Rules: paste `firebase-realtime.rules.json` > **Publish**.

Older app builds do not sign in, so they stop reading and writing the database once step 5 is done.

## Testing the rules

```bash
cd tests/firebase-rules && npm install && npm test   # Firebase emulator, needs Java 17+
```

Over a hundred checks cover anonymous callers, riders, other riders, drivers, other drivers, fleet owners, staff and food stores.
Run it after any change to the rules.

## Changing the rules or the data model

- Claim names are set in `app/Services/Firebase/RealtimeTokenService.php`. Do not name a claim `user_id`: Firebase
  already puts that name (the uid) in every token.
- `requests/{id}/driver_id` and `owner_id` are maintained by `App\Observers\RequestRealtimeDriverObserver`.
- Rules cannot hide individual fields: a client that may read a node reads all of it. Nodes that many users can
  list (`drivers`, `bid-meta`) must hold only what the apps need to show (location and availability; a bidding
  driver's name and photo). Do not add phone numbers, e-mail addresses or documents to them.
