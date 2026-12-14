<?php

namespace App\Services\Firebase;

use App\Base\Constants\Auth\Role;
use App\Models\User;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;

/**
 * Issues the Firebase custom token that every client (user app, driver app, admin / dispatch web panels)
 * signs in with before it touches the Realtime Database.
 *
 * The Realtime Database security rules (docs/firebase/firebase-realtime.rules.json) authorise purely from
 * the claims below, which only THIS server can set:
 *
 *   account_id - users.id of the signed-in account (support chat ownership)
 *   rider_id   - the rider's users.id            (rider role; NOT named user_id: Firebase reserves that in every token)
 *   driver_id  - drivers.id                       (driver role)
 *   driver_key - "driver_<drivers.id>", the key of the driver's node under /drivers
 *   owner_id   - owners.id                        (fleet owner role)
 *   staff      - true for admin / dispatcher / agent / franchise / custom panel roles
 *   role       - informational
 */
class RealtimeTokenService
{
    /** Roles that sign in through the mobile apps; anything else is a web-panel (staff) role. */
    private const APP_ROLES = [Role::USER, Role::DRIVER, Role::OWNER, Role::STORE_OWNER];

    public function __construct(private FirebaseAuth $auth)
    {
    }

    public function claimsFor(User $user): array
    {
        $slugs = $user->roles()->pluck('slug')->all();

        $claims = [
            'account_id' => (int) $user->id,
            'role' => $slugs[0] ?? 'user',
            'staff' => count(array_diff($slugs, self::APP_ROLES)) > 0,
        ];

        if (in_array(Role::USER, $slugs, true)) {
            $claims['rider_id'] = (int) $user->id;
        }

        if (in_array(Role::DRIVER, $slugs, true) && $user->driver) {
            $claims['driver_id'] = (int) $user->driver->id;
            $claims['driver_key'] = 'driver_' . $user->driver->id;
        }

        if (in_array(Role::OWNER, $slugs, true) && $user->owner) {
            $claims['owner_id'] = (int) $user->owner->id;
        }

        return $claims;
    }

    public function tokenFor(User $user): string
    {
        // uid is stable per account, so one Firebase user per Restart user.
        return $this->auth->createCustomToken('restart_user_' . $user->id, $this->claimsFor($user))->toString();
    }
}
