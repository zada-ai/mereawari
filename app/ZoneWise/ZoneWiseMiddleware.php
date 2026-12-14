<?php

namespace App\ZoneWise;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ZONEWISE (web group): puts the settings pages into "edit zone X" mode when the
 * admin picked a zone (?zone_id= on page load, X-Zone-Edit header on save).
 */
class ZoneWiseMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $page = $request->segment(1);
        if (!$page || !isset(ZoneContext::EDIT_PAGES[$page])) {
            return $next($request);
        }

        $zone = trim((string) ($request->header('X-Zone-Edit') ?: $request->query('zone_id', '')));
        if ($zone === '' || $zone === 'all') {
            return $next($request);
        }

        // only a logged-in admin panel user; the route's own auth/permission still applies
        if (!auth()->check() || !self::allowed(ZoneContext::EDIT_PAGES[$page][3])) {
            return $next($request);
        }

        if (!DB::table('zones')->where('id', $zone)->exists()) {
            return response()->json(['alertMessage' => 'Unknown zone selected.'], 422);
        }

        $strict = !in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        if ($strict) {
            ZoneSql::seed($page, $zone);
        }
        ZoneContext::get()->setEdit($zone, $strict, $page);

        return $next($request);
    }

    /** Same rule as the app's RouteNeedsPermission middleware. */
    public static function allowed(string $permission): bool
    {
        try {
            if (!function_exists('access')) {
                return false;
            }
            return access()->hasRole('owner') || access()->hasPermissions([$permission]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
