<?php

namespace Modules\Courier\Http\Middleware;

use App\Base\Constants\Auth\Permission;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict Courier admin routes to users who can access the main admin dashboard.
 */
class EnsureCourierAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            abort(403, 'Unauthorized');
        }

        if (! access()->hasPermissions([Permission::ACCESS_DASHBOARD])) {
            abort(403, 'You do not have permission to access Courier admin.');
        }

        return $next($request);
    }
}
