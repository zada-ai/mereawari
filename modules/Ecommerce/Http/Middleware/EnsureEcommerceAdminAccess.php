<?php

namespace Modules\Ecommerce\Http\Middleware;

use App\Base\Constants\Auth\Permission;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Ecommerce\Services\EcommerceAdminCounts;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict Ecommerce admin routes to users who can access the main admin dashboard.
 * Prevents store owners / drivers / customers with a Sanctum session from hitting ops endpoints.
 */
class EnsureEcommerceAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Unauthorized');
        }

        if (! access()->hasPermissions([Permission::ACCESS_DASHBOARD])) {
            abort(403, 'You do not have permission to access Ecommerce admin.');
        }

        // Counts for the sidebar's approval badges (evaluated only when an Inertia page is rendered).
        Inertia::share('ecommerceMenuCounts', fn () => app(EcommerceAdminCounts::class)->menu());

        return $next($request);
    }
}
