<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;

class FoodDeliveryAuthRedirect
{
    public static function isFoodDeliveryRequest(Request $request): bool
    {
        return str_starts_with($request->path(), 'food-delivery');
    }

    public static function guestLoginPath(): string
    {
        return '/food-delivery/login';
    }

    public static function customerLoginPath(): string
    {
        $userLogin = Setting::where('name', 'user_login')->value('value');
        $segment = is_string($userLogin) && trim($userLogin) !== '' ? trim($userLogin) : 'user';

        return 'login/'.$segment;
    }

    public static function adminLoginPath(): string
    {
        $adminLogin = Setting::where('name', 'admin_login')->value('value');
        $segment = is_string($adminLogin) && trim($adminLogin) !== '' ? trim($adminLogin) : 'admin';

        return 'login/'.$segment;
    }

    public static function redirectGuest(Request $request): string
    {
        if (self::isFoodDeliveryRequest($request)) {
            return self::guestLoginPath();
        }

        if ($request->path() === 'create-booking') {
            return self::customerLoginPath();
        }

        return self::adminLoginPath();
    }
}
