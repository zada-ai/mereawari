<?php

namespace Modules\Ecommerce\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate the marketplace admin actions that move money or change orders behind their own permission:
 *   ecommerce_permission:support  - cancel / retry orders, decide returns, offer pickups again
 *   ecommerce_permission:finance  - payouts, adjustments, withholds, gateway refunds
 * Reading the pages needs only dashboard access (EnsureEcommerceAdminAccess). Existing admins are granted both permissions
 * by the migration that creates them, so nobody loses a capability.
 */
class EnsureEcommercePermission
{
    public const SLUGS = ['support' => 'ecommerce-support', 'finance' => 'ecommerce-finance'];

    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $slug = self::SLUGS[$kind] ?? null;
        abort_if($slug === null, 500, 'Unknown Ecommerce permission.');

        if (! $request->user() || ! access()->hasPermissions([$slug])) {
            abort(403, 'You do not have permission for this Ecommerce action ('.$slug.').');
        }

        return $next($request);
    }
}
