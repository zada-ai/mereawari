<?php

namespace Modules\FoodDelivery\Http\Middleware;

use App\Base\Constants\Auth\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict Food Delivery admin routes to users who can access the main admin dashboard.
 * Prevents store owners / drivers / customers with a Sanctum session from hitting ops endpoints.
 */
class EnsureFoodAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(403, 'Unauthorized');
        }

        if (! access()->hasPermissions([Permission::ACCESS_DASHBOARD])) {
            abort(403, 'You do not have permission to access Food Delivery admin.');
        }

        return $next($request);
    }
}
