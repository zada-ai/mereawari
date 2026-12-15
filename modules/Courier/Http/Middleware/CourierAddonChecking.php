<?php

namespace Modules\Courier\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CourierAddonChecking
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((int) get_settings(config('courier.setting_key', 'courier-delivery-addon')) !== 1) {
            abort(403, 'Courier addon is disabled.');
        }

        return $next($request);
    }
}
