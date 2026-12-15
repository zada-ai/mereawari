<?php

namespace Modules\Grocery\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GroceryUserWebAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        $enabled = (int) get_settings(
            config('grocery.user_web_setting_key', 'grocery-delivery-user-web-addon')
        );

        if ($enabled !== 1) {
            abort(403, 'Grocery customer ordering is disabled.');
        }

        return $next($request);
    }
}
