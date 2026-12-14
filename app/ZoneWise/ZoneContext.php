<?php

namespace App\ZoneWise;

use Illuminate\Support\Facades\DB;

/**
 * ZONEWISE: decides which zone the current request belongs to.
 *
 *  - editZone():    admin is editing a zone's own settings (?zone_id= / X-Zone-Edit header)
 *  - rideZone():    pickup zone of the ride (pick_lat / pick_lng on api requests)
 *  - runtimeZone(): rideZone, else zone of the logged-in driver / user (app side)
 *
 * Bound as a scoped singleton: fresh for every request and every queue job.
 */
class ZoneContext
{
    /**
     * Admin pages whose settings can be saved per zone.
     * page => [table, categories (settings) or modules (third party), extra setting names]
     */
    public const EDIT_PAGES = [
        'wallet-settings' => ['settings', ['Wallet'], [
            'driver_wallet_minimum_amount_to_get_an_order', 'minimum_wallet_amount_for_transfer',
            'owner_wallet_minimum_amount_to_get_an_order', 'minimum_amount_added_to_wallet',
            'minimum_wallet_amount_for_withdrawal',
        ], 'wallet-settings-view'],
        'tip-settings' => ['settings', ['tip_settings'], [
            'minimum_tip_amount', 'enable_driver_tips_feature',
        ], 'tip-settings-view'],
        'referral-settings' => ['settings', ['referral'], [
            'referral_commission_amount_for_user', 'enable_user_referral_earnings', 'referral_type',
            'referral_commission_for_new_user_from_referer_user', 'referral_commission_for_new_driver_from_referer_user',
            'enable_referral_condition_by_ride_count', 'enable_referral_condition_by_earning',
            'referral_condition_user_ride_count', 'referral_condition_driver_ride_count',
            'referral_condition_user_spent_amount', 'referral_condition_driver_earning_amount',
        ], 'referral-settings-view'],
        'driver-referral-settings' => ['settings', ['driver_referral'], [
            'driver_referral_type', 'referral_commission_for_new_user_from_referer_driver',
            'referral_commission_for_new_driver_from_referer_driver', 'enable_driver_referral_condition_by_earning',
            'enable_driver_referral_condition_by_ride_count', 'driver_referral_condition_user_ride_count',
            'driver_referral_condition_driver_ride_count', 'driver_referral_condition_user_spent_amount',
            'driver_referral_condition_driver_earning_amount', 'enable_driver_referral_earnings',
            'referral_commission_amount_for_driver',
        ], 'driver-referral-settings-view'],
        'franchiser-referral-settings' => ['settings', ['franchiser_referral'], [
            'franchiser_referral_type', 'enable_franchiser_referral_condition_by_earning',
            'enable_franchiser_referral_condition_by_ride_count', 'franchiser_referral_condition_driver_ride_count',
            'franchiser_referral_condition_driver_earning_amount', 'enable_franchiser_referral_earnings',
            'referral_commission_amount_for_franchiser',
        ], 'franchiser-referral-settings-view'],
        'payment-gateway' => ['third_party_settings', ['payment'], [], 'payment-gateway-settings-view'],
        'sms-gateway' => ['third_party_settings', ['sms'], [], 'sms-gateway-settings-view'],
    ];

    protected bool $hasExplicit = false;
    protected ?string $explicit = null;
    protected array $memo = [];
    protected bool $busy = false;

    protected ?string $editZone = null;
    protected bool $editStrict = false;
    protected ?string $editPage = null;

    public static function get(): self
    {
        return app(self::class);
    }

    /** Force the ride zone (null clears it). */
    public function setExplicit(?string $zoneId): void
    {
        $this->hasExplicit = true;
        $this->explicit = $zoneId ?: null;
    }

    public function setEdit(?string $zoneId, bool $strict, ?string $page): void
    {
        $this->editZone = $zoneId ?: null;
        $this->editStrict = $strict;
        $this->editPage = $page;
    }

    public function editZone(): ?string
    {
        return $this->editZone;
    }

    public function editStrict(): bool
    {
        return $this->editStrict;
    }

    /** [table, keys, names, permission] of the page being edited, or null. */
    public function editSpec(): ?array
    {
        return $this->editPage ? (self::EDIT_PAGES[$this->editPage] ?? null) : null;
    }

    /** Zone used for Setting / ThirdPartySetting reads. */
    public function settingsZone(): ?string
    {
        return $this->editZone ?? $this->runtimeZone();
    }

    /** Pickup zone of the ride being priced / created (app api only). */
    public function rideZone(): ?string
    {
        if ($this->hasExplicit) {
            return $this->explicit;
        }
        $r = $this->req();
        if (!$r || !$r->is('api/*')) {
            return null;
        }
        $lat = $r->input('pick_lat');
        $lng = $r->input('pick_lng');
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }

        return $this->memo('pick:' . $lat . ',' . $lng, function () use ($lat, $lng) {
            if (!function_exists('find_zone')) {
                return null;
            }
            $zone = find_zone((float) $lat, (float) $lng);
            return $zone ? (string) $zone->id : null;
        });
    }

    /** Zone of the app side request (never the admin panel). */
    public function runtimeZone(): ?string
    {
        if ($this->editZone !== null) {
            return null;
        }
        return $this->rideZone() ?? $this->actorZone();
    }

    protected function actorZone(): ?string
    {
        if ($this->busy) {
            return null;
        }
        try {
            $user = auth()->user();
        } catch (\Throwable $e) {
            $user = null;
        }

        if ($user) {
            return $this->memo('u:' . $user->getKey(), function () use ($user) {
                $driverZone = DB::table('drivers')->where('user_id', $user->getKey())->value('zone_id');
                if ($driverZone) {
                    return (string) $driverZone;
                }
                if (method_exists($user, 'hasRole') && $user->hasRole('user')) {
                    return $user->zone_id ? (string) $user->zone_id : null;
                }
                return null; // admins, owners, agents ... : default settings
            });
        }

        $r = $this->req();
        if (!$r) {
            return null;
        }

        // OTP before login: the account's zone, else a zone of the caller's country
        // that has its own SMS settings (so a Cape Town number uses the South Africa account)
        if ($r->is('api/*') && preg_match('#(^|/)(mobile-otp|send-otp)$#', $r->path()) && $r->filled('mobile')) {
            $mobile = (string) $r->input('mobile');
            $cc = preg_replace('/\D/', '', (string) ($r->input('country_code') ?: $r->input('country', '')));
            return $this->memo('m:' . $cc . ':' . $mobile, function () use ($mobile, $cc) {
                $ids = DB::table('users')->where('mobile', $mobile)->pluck('zone_id', 'id');
                if ($ids->isNotEmpty()) {
                    $driverZone = DB::table('drivers')->whereIn('user_id', $ids->keys())->whereNotNull('zone_id')->value('zone_id');
                    if ($driverZone) {
                        return (string) $driverZone;
                    }
                    $userZone = $ids->filter()->first();
                    if ($userZone) {
                        return (string) $userZone;
                    }
                }
                if ($cc === '') {
                    return null;
                }
                $zones = DB::table('zones')
                    ->join('service_locations', 'service_locations.id', '=', 'zones.service_location_id')
                    ->join('countries', 'countries.id', '=', 'service_locations.country')
                    ->whereRaw("REPLACE(REPLACE(countries.dial_code, '+', ''), ' ', '') = ?", [$cc])
                    ->where('zones.active', 1)
                    ->orderBy('zones.name')
                    ->pluck('zones.id');
                // only a zone whose own SMS setup can really send (gateway with sender code + keys)
                foreach ($zones as $zid) {
                    $rows = DB::table('third_party_settings')->where('zone_id', $zid)->where('module', 'sms')->pluck('value', 'name');
                    if ($rows->isEmpty()) {
                        continue;
                    }
                    $active = null;
                    foreach ($rows as $name => $value) {
                        if ((string) $value === '1' && strpos($name, 'enable_') === 0 && $name !== 'enable_firebase_otp_control') {
                            $active = $name;
                            break;
                        }
                    }
                    if (!$active || !method_exists(\App\Http\Controllers\Api\V1\Auth\LoginController::class, $active)) {
                        continue;
                    }
                    if ($active === 'enable_pingzaar' && trim((string) ($rows['pingzaar_sms_token'] ?? '')) === ''
                        && trim((string) ($rows['pingzaar_wa_secret'] ?? '')) === '') {
                        continue;
                    }
                    return (string) $zid;
                }
                return null;
            });
        }

        // web payment pages opened from the app: ?user_id=
        if (!$r->is('api/*') && $r->filled('user_id') && ctype_digit((string) $r->input('user_id'))) {
            $uid = (int) $r->input('user_id');
            return $this->memo('w:' . $uid, function () use ($uid) {
                $driverZone = DB::table('drivers')->where('user_id', $uid)->value('zone_id');
                if ($driverZone) {
                    return (string) $driverZone;
                }
                $zone = DB::table('users')->where('id', $uid)->value('zone_id');
                return $zone ? (string) $zone : null;
            });
        }

        return null;
    }

    protected function memo(string $key, \Closure $fn): ?string
    {
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }
        if ($this->busy) {
            return null;
        }
        $this->busy = true;
        try {
            $value = $fn();
        } catch (\Throwable $e) {
            $value = null;
        } finally {
            $this->busy = false;
        }
        return $this->memo[$key] = $value;
    }

    protected function req()
    {
        // queue workers / artisan: no http request, use default settings
        if (app()->runningInConsole() || !app()->bound('request')) {
            return null;
        }
        return app('request');
    }
}
