<?php

namespace Modules\Grocery\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GroceryAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(config('grocery.setting_key', 'grocery-delivery-addon'));

        if ($enabled !== 1) {
            abort(403, 'Grocery addon is disabled.');
        }

        return $next($request);
    }
}
