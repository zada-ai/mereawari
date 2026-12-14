<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use App\Models\Setting;
use App\Support\FoodDeliveryAuthRedirect;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        if ($request->expectsJson()) {
            return null;
        }

        // Guests trying to access customer web booking should see customer login
        // (never return 'login' or 'login/' to avoid redirect loop with /login -> /create-booking)
        $path = $request->path();
        if (FoodDeliveryAuthRedirect::isFoodDeliveryRequest($request)) {
            return ltrim(FoodDeliveryAuthRedirect::guestLoginPath(), '/');
        }

        if ($path === 'create-booking') {
            $user_login = Setting::where('name', 'user_login')->pluck('value')->first();
            $segment = (is_string($user_login) && trim($user_login) !== '') ? trim($user_login) : 'user';
            return 'login/' . $segment;
        }

        return FoodDeliveryAuthRedirect::adminLoginPath();
    }
}
