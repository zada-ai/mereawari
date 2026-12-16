<?php

use Carbon\Carbon;
use Ramsey\Uuid\Uuid;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use App\Models\Access\Permission;
use Illuminate\Cache\TaggableStore;
use App\Base\SMSTemplate\SMSTemplate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use MatanYadaev\EloquentSpatial\Objects\Point;
use App\Base\Constants\Auth\Role as RoleSlug;
use App\Base\Services\Setting\SettingContract;
use App\Helpers\Notification\AdminInformation;
use App\Base\Services\Hash\HashGeneratorContract;
use App\Base\Libraries\QueryFilter\FilterContract;
use App\Base\Services\OTP\Generator\OTPGeneratorContract;
use MatanYadaev\EloquentSpatial\Objects\LineString;
use App\Models\Admin\Zone;
use App\Models\Admin\Setting;
use App\Models\Languages;
use App\Models\Admin\Driver;
use App\Models\ThirdPartySetting;
use App\Models\Admin\Airport;
use App\Models\Admin\PeakZone;
use App\Models\Admin\ServiceLocation;



/**
 * Custom helper functions.
 */

if (!function_exists('starts_with')) {
    /**
     * Determine if a given string starts with a given substring.
     *
     * @param  string  $haystack
     * @param  string|array  $needles
     * @return bool
     */
    function starts_with($haystack, $needles)
    {
        return Str::startsWith($haystack, $needles);
    }
}

if (!function_exists('array_except')) {
    /**
     * Get all of the given array except for a specified array of keys.
     *
     * @param  array  $array
     * @param  array|string  $keys
     * @return array
     */
    function array_except($array, $keys)
    {
        return Arr::except($array, $keys);
    }
}

if (!function_exists('get_active_zones_for_location')) {
    function get_active_zones_for_location(string $serviceLocationId): \Illuminate\Database\Eloquent\Collection
    {
        return \App\Base\Filters\Admin\ZoneFilter::forMobileApi($serviceLocationId)->get(['id', 'name']);
    }
}

if (!function_exists('driver_zone_filter_column')) {
    function driver_zone_filter_column(): string
    {
        return (new \App\Models\Admin\Driver)->getTable() . '.zone_id';
    }
}

if (!function_exists('ride_debug_channel')) {
    function ride_debug_channel(): string
    {
        return 'activity';
    }
}

if (!function_exists('ride_step_prefix')) {
    function ride_step_prefix(int $step): string
    {
        return \App\Http\Controllers\Api\V1\BaseController::rideStepTag($step);
    }
}

if (!function_exists('banner_promo_disk')) {
    function banner_promo_disk(): string
    {
        return 'public';
    }
}

if (!function_exists('banner_promo_folder')) {
    function banner_promo_folder(): string
    {
        return 'banner_promotions';
    }
}

if (!function_exists('store_banner_promo_image')) {
    function store_banner_promo_image($file): string
    {
        return $file->store(banner_promo_folder(), banner_promo_disk());
    }
}

if (!function_exists('h3_sms_endpoint')) {
    function h3_sms_endpoint(): string
    {
        return 'https://secure.h3techs.com/sms/api/send';
    }
}

if (!function_exists('h3_sms_credentials')) {
    function h3_sms_credentials(): array
    {
        return [
            'email' => get_sms_settings('h3_email'),
            'key'   => get_sms_settings('h3_key'),
            'mask'  => get_sms_settings('h3_mask'),
        ];
    }
}

if (!function_exists('send_h3_sms')) {
    function send_h3_sms(string $to, string $message): ?string
    {
        $creds = h3_sms_credentials();
        $body = http_build_query([
            'email'   => $creds['email'],
            'key'     => $creds['key'],
            'mask'    => $creds['mask'],
            'to'      => $to,
            'message' => $message,
        ]);
        $ch = curl_init(h3_sms_endpoint());
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);
        return $response === false ? null : (string) $response;
    }
}

if (!function_exists('recent_verified_otp_window_minutes')) {
    function recent_verified_otp_window_minutes(): int
    {
        return 10;
    }
}

if (!function_exists('minimum_wallet_amount_for_recharge')) {
    function minimum_wallet_amount_for_recharge()
    {
        return get_settings(\App\Base\Constants\Setting\Settings::MINIMUM_AMOUNT_ADDED_TO_WALLET);
    }
}

if (!function_exists('bump_memory_for_maps')) {
    function bump_memory_for_maps(): void
    {
        ini_set('memory_limit', map_render_memory_limit());
    }
}

if (!function_exists('map_render_memory_limit')) {
    function map_render_memory_limit(): string
    {
        return '256M';
    }
}

if (!function_exists('save_payment_gateway_setting')) {
    function save_payment_gateway_setting(string $name, $value): void
    {
        \App\Models\ThirdPartySetting::updateOrCreate(
            ['name' => $name, 'module' => 'payment'],
            ['value' => $value]
        );
    }
}

if (!function_exists('stripe_minimum_pkr_amount')) {
    function stripe_minimum_pkr_amount(): float
    {
        $configured = get_payment_settings('stripe_min_pkr_amount');
        if ($configured && is_numeric($configured)) {
            return (float) $configured;
        }
        // Stripe requires ~£0.30 minimum per charge. £0.30 ≈ 120 PKR (buffer for FX drift).
        return 120.0;
    }
}

if (!function_exists('uuid')) {
    /**
     * Generate Uuid string.
     *
     * @return string
     */
    function uuid()
    {
        return Uuid::uuid4()->toString();
    }
}

if (!function_exists('str_random')) {
    /**
     * Generate a more truly "random" alpha-numeric string.
     *
     * @param  int  $length
     * @return string
     *
     * @throws \RuntimeException
     */
    function str_random($length = 16)
    {
        return Str::random($length);
    }
}

if (!function_exists('studly_case')) {
    /**
     * Convert a value to studly caps case.
     *
     * @param  string  $value
     * @return string
     */
    function studly_case($value)
    {
        return Str::studly($value);
    }
}

if (!function_exists('is_valid_uuid')) {
    /**
     * Check if the UUID is valid.
     *
     * @param string $uuid
     * @return bool
     */
    function is_valid_uuid($uuid)
    {
        return Uuid::isValid($uuid);
    }
}
if (!function_exists('convert_currency_to_usd')) {
    /**
     * Check if the currency is valid and convert the currency to USD.
     *
     * @param string $amount
     * @return bool
     */
    function convert_currency_to_usd($currency_code, $amount)
    {
        if ($currency_code == 'USD') {
            return array(
                'converted_amount' => $amount,
                'converted_type' => 'USD-USD',
            );
        }
        $usd_amount = Cache::get($currency_code) ?: null;

        if ($usd_amount == null) {
            $get_usd_amount = get_and_set_currency_value_using_curreny_layer();

            if (!$get_usd_amount) {
                return array(
                    'converted_amount' => 0,
                    'converted_type' => $currency_code . '-USD',
                );
            }
        }

        $usd_amount = Cache::get($currency_code) ?: null;

        $converted_amount = ($amount / $usd_amount);
        $converted_type = $currency_code . "-USD";

        return array(
            'converted_amount' => number_format((float)$converted_amount, 2, '.', ''),
            'converted_type' => $converted_type,
        );
    }
}

if (!function_exists('get_and_set_currency_value_using_curreny_layer')) {

    /**
     * Check if the currency is valid and convert the currency to USD.
     *
     * @param string $amount
     * @return bool
     */
    function get_and_set_currency_value_using_curreny_layer()
    {
        $endpoint = 'live';
        $access_key = 'bf2ce041ad76f21bf70835b4840f6a67';

        $source = 'USD';

        // initialize CURL:
        $ch = curl_init('http://apilayer.net/api/' . $endpoint . '?access_key=' . $access_key . '&source=' . $source . '&format=1');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        // get the (still encoded) JSON data:
        $json = curl_exec($ch);
        curl_close($ch);

        // Decode JSON response:
        $currency_lists = json_decode($json, true);
        $currency_array = $currency_lists['quotes'];

        foreach ($currency_array as $key => $value) {
            $key = str_replace("USD", "", $key);
            Cache::put($key, $value, 1440);
        }

        return true;
    }
}




if (!function_exists('get_distance_matrix')) {
    function get_distance_matrix($pick_lat, $pick_lng, $drop_lat, $drop_lng, $traffic = false)
    {
        $client = new \GuzzleHttp\Client();
        $url = 'https://maps.googleapis.com/maps/api/distancematrix/json';
        $args = [
            'units' => "imperial",
            'origins' => "$pick_lat,$pick_lng",
            'destinations' => "$drop_lat,$drop_lng",
            'key' => get_map_settings('google_map_key')
        ];
        //YOUR_GOOGLE_API_KEY



        if ($traffic) {
            $args['departure_time'] = 'now';
        }

        $query = http_build_query($args);

        $res = $client->request('GET', "$url?$query");

        if ($res->getStatusCode() == 200) {
            return \GuzzleHttp\json_decode($res->getBody()->getContents());
        }
    }
}

if (!function_exists('get_duration_text_from_distance_matrix')) {
    function get_duration_text_from_distance_matrix($distance_matrix)
    {
        $element = get_first_element_in_distance_matrix($distance_matrix);

        if (isset($element)) {
            if (isset($element->duration_in_traffic)) {
                return $element->duration_in_traffic->text;
            }
            elseif (isset($element->duration)) {
                return $element->duration->text;
            }
        }

        return null;
    }
}


if (!function_exists('get_distance_value_from_distance_matrix')) {
    function get_distance_value_from_distance_matrix($distance_matrix)
    {
        $element = get_first_element_in_distance_matrix($distance_matrix);

        if (isset($element) && isset($element->distance)) {
            return (float)$element->distance->value;
        }

        return null;
    }
}

if (!function_exists('get_duration_value_from_distance_matrix')) {
    function get_duration_value_from_distance_matrix($distance_matrix)
    {
        $element = get_first_element_in_distance_matrix($distance_matrix);

        if (isset($element)) {
            if (isset($element->duration_in_traffic)) {
                return (int)$element->duration_in_traffic->value;
            }
            elseif (isset($element->duration)) {
                return (int)$element->duration->value;
            }
        }
    }
}

if (!function_exists('kilometer_to_miles')) {
    function kilometer_to_miles($km)
    {
        return $km * 0.621371;
    }
}

if (!function_exists('miles_to_km')) {
    function miles_to_km($miles)
    {
        return $miles * 1.60934;
    }
}

if (!function_exists('get_distance_text_from_distance_matrix')) {
    function get_distance_text_from_distance_matrix($distance_matrix)
    {
        $element = get_first_element_in_distance_matrix($distance_matrix);

        if (isset($element) && isset($element->distance)) {
            return $element->distance->text;
        }

        return null;
    }
}

if (!function_exists('get_first_element_in_distance_matrix')) {
    function get_first_element_in_distance_matrix($distance_matrix)
    {
        if (!isset($distance_matrix) || $distance_matrix->status != 'OK') {
            return null;
        }

        if (!is_array($distance_matrix->rows) || empty($distance_matrix->rows)) {
            return null;
        }

        $row = $distance_matrix->rows[0];

        if (!is_array($row->elements) || empty($row->elements)) {
            return null;
        }

        return $row->elements[0];
    }
}



if (!function_exists('distance_between_two_coordinates')) {
    function distance_between_two_coordinates($lat1, $lon1, $lat2, $lon2, $unit)
    {
        if (($lat1 == $lat2) && ($lon1 == $lon2)) {
            return 0;
        }
        else {
            $theta = $lon1 - $lon2;
            $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
            $dist = acos($dist);
            $dist = rad2deg($dist);
            $miles = $dist * 60 * 1.1515;
            $unit = strtoupper($unit);

            if ($unit == "K") {
                return ($miles * 1.609344);
            }
            else if ($unit == "M") {
                return ($miles * 0.8684);
            }
            else {
                return $miles;
            }
        }
    }
}


if (!function_exists('get_current_curreny_value')) {
    function get_current_curreny_value()
    {
        $endpoint = 'live';
        $access_key = 'bf2ce041ad76f21bf70835b4840f6a67';

        $source = 'USD';
        $currencies = 'INR';
        $amount = 10;

        // initialize CURL:
        $ch = curl_init('http://apilayer.net/api/' . $endpoint . '?access_key=' . $access_key . '&source=' . $source . '&format=1');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        // get the (still encoded) JSON data:
        $json = curl_exec($ch);
        curl_close($ch);

        // Decode JSON response:
        $currency_lists = json_decode($json, true);

        // echo "<pre>";print_r();die();
        $currency_array = $currency_lists['quotes'];

        Cache::put("currency_cache", "yes", 1440);

        foreach ($currency_array as $key => $value) {
            $key = str_replace("USD", "", $key);
            Cache::put($key, $value, 1440);
        }

        return $currency_array;
    }
}

if (!function_exists('generate_otp')) {
    /**
     * Generate a random OTP.
     *
     * @param int|null $length Default value is 6 | Maximum value is 9
     * @return string
     */
    function generate_otp($length = null)
    {
        return app(OTPGeneratorContract::class)->generate($length);
    }
}

if (!function_exists('is_valid_mobile_number')) {
    /**
     * Check if the mobile number is valid.
     *
     * @param string $mobile
     * @return bool
     */
    function is_valid_mobile_number($mobile)
    {
        return preg_match('/^[0-9]+$/', $mobile);
    }
}

if (!function_exists('is_valid_email')) {
    /**
     * Check if the email address is valid.
     *
     * @param string $email
     * @return bool
     */
    function is_valid_email($email)
    {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}

if (!function_exists('is_valid_city_id')) {
    /**
     * Check if the city id is valid.
     *
     * @param string $cityId
     * @return bool
     */
    function is_valid_city_id($cityId)
    {
        return Validator::make(
        ['city_id' => $cityId],
        ['city_id' => 'required|uuid|exists:cities,id']
        )->passes();
    }
}

if (!function_exists('is_valid_date')) {
    /**
     * Validate the date time string and return the Carbon instance if needed.
     *
     * @param string $date
     * @param bool $returnDate
     * @return bool|\Carbon\Carbon
     */
    function is_valid_date($date, $returnDate = true)
    {
        if (Validator::make(['date' => $date], ['date' => 'required|date'])->fails()) {
            return false;
        }

        return $returnDate ?Carbon::parse($date) : true;
    }
}

if (!function_exists('hash_check')) {
    /**
     * Check the given plain value against a hash.
     *
     * @param  string  $value
     * @param  string  $hashedValue
     * @return bool
     */
    function hash_check($value, $hashedValue)
    {
        return app('hash')->check($value, $hashedValue);
    }
}

if (!function_exists('driver_uuid')) {
    /**
     * Generate Uuid string.
     *
     * @return string
     */
    function driver_uuid()
    {
        do {
            $uuid = str_random(10);
        } while (Driver::whereUuid($uuid)->exists());

        return $uuid;
    }
}


if (!function_exists('structure_for_socket')) {
    /**
     * Check the given plain value against a hash.
     *
     * @param  uuid  $id
     * @param  string  $user_type
     * @param  string $message
     * @param  string $event
     * @return bool
     */
    function structure_for_socket($id, $user_type, $message, $event)
    {
        $structure = array();
        $structure['id'] = $id;
        $structure['user_type'] = $user_type;
        $structure['message'] = $message;
        $structure['event'] = $event;
        return $structure;
    }
}


if (!function_exists('access')) {
    /**
     * Get the singleton Access instance.
     *
     * @param string|null $guard
     * @return \App\Base\Libraries\Access\Access
     */
    function access($guard = null)
    {
        $access = app('access');

        if (is_null($guard)) {
            return $access;
        }

        return $access->guard($guard);
    }
}

if (!function_exists('sms')) {
    /**
     * Get the SMS sender instance.
     *
     * @param string|array|null $numbers
     * @param string|null $message
     * @param int|null $type
     * @return \App\HappyLocate\Libraries\SMS\SMS
     */
    function sms($numbers = null, $message = null, $type = null)
    {
        return app('sms')->to($numbers)->message($message)->type($type);
    }
}

if (!function_exists('sms_template')) {
    /**
     * Get the message generated using the SMS template.
     *
     * @param string $name
     * @param array $replace
     * @param string|null $locale
     * @return string
     */
    function sms_template($name, array $replace = [], $locale = null)
    {
        return (new SMSTemplate($name, $replace, $locale))->getMessage();
    }
}

if (!function_exists('filter')) {
    /**
     * Get the Query String Filter instance.
     *
     * @param \Illuminate\Database\Eloquent\Builder|null $builder
     * @param \League\Fractal\TransformerAbstract|callable|null $transformer
     * @param \App\HappyLocate\Libraries\QueryFilter\FilterContract|null $customFilter
     * @return \App\HappyLocate\Libraries\QueryFilter\QueryFilter
     */
    function filter(?Builder $builder = null, $transformer = null, ?FilterContract $customFilter = null)
    {
        $queryFilter = app('query-filter');

        if (!is_null($builder)) {
            $queryFilter = $queryFilter->builder($builder);
        }

        if (!is_null($transformer)) {
            $queryFilter = $queryFilter->transformWith($transformer);
        }

        if (!is_null($customFilter)) {
            $queryFilter = $queryFilter->customFilter($customFilter);
        }

        return $queryFilter;
    }
}

if (!function_exists('get_sms_settings')) {
    function get_sms_settings($key)
    {

        return ThirdPartySetting::where('module', 'sms')->whereName($key)->pluck('value')->first();
    }
}
if (!function_exists('get_active_sms_settings')) {
    function get_active_sms_settings()
    {
        $zoneId = null;
        if (class_exists(\App\ZoneWise\ZoneContext::class)) {
            $zoneId = \App\ZoneWise\ZoneContext::get()->settingsZone();
        }

        if ($zoneId) {
            $val = ThirdPartySetting::where('zone_id', $zoneId)->where('module', 'sms')->where('value', "1")
                ->where('name', 'like', 'enable\_%')->where('name', '!=', 'enable_firebase_otp_control')
                ->orderByRaw("name = 'enable_firebase_otp' DESC")->pluck('name')->first();
            if ($val) {
                return $val;
            }
        }

        return ThirdPartySetting::where(function($q) {
            $q->whereNull('zone_id')->orWhere('zone_id', '');
        })->where('module', 'sms')->where('value', "1")
            ->where('name', 'like', 'enable\_%')->where('name', '!=', 'enable_firebase_otp_control')
            ->orderByRaw("name = 'enable_firebase_otp' DESC")->pluck('name')->first()
        ?? ThirdPartySetting::where('module', 'sms')->where('value', "1")
            ->where('name', 'like', 'enable\_%')->where('name', '!=', 'enable_firebase_otp_control')
            ->orderByRaw("name = 'enable_firebase_otp' DESC")->pluck('name')->first();
    }
}
if (!function_exists('db_setting')) {
    /**
     * Get the database setting value.
     *
     * @param string $name
     * @param mixed|null $default
     * @return SettingContract|\Illuminate\Foundation\Application|mixed|null
     */
    function db_setting($name = null, $default = null)
    {
        $setting = app(SettingContract::class);

        if (is_null($name)) {
            return $setting;
        }

        return $setting->get($name, $default);
    }
}

if (!function_exists('hash_generator')) {
    /**
     * Get the hash generator instance or the hash (with arguments).
     *
     * @param int|null $length
     * @param string|null $prefix
     * @param string|null $suffix
     * @param string|null $extension
     * @return HashGeneratorContract|\Illuminate\Foundation\Application|mixed|string
     */
    function hash_generator($length = null, $prefix = null, $suffix = null, $extension = null)
    {
        $hashGenerator = app(HashGeneratorContract::class);

        if (func_num_args() === 0) {
            return $hashGenerator;
        }

        return $hashGenerator->make($length, $prefix, $suffix, $extension);
    }
}

if (!function_exists('is_cache_taggable')) {
    /**
     * Check if the current cache store supports tagging.
     * Run the provided closure function if tagging is supported.
     *
     * @param Closure|null $closure
     * @return bool|mixed
     */
    function is_cache_taggable(?Closure $closure = null)
    {
        if (Cache::getStore() instanceof TaggableStore) {
            return $closure ? $closure() : true;
        }

        return false;
    }
}

if (!function_exists('model_cache_tag')) {
    /**
     * Get the model's cache tag.
     * Manually add another tag to the tag list if provided.
     *
     * @param Model $model
     * @param string|mixed $additionalTag
     * @return array|string
     */
    function model_cache_tag(Model $model, $additionalTag = null)
    {
        $tag = 'model_' . $model->getTable();

        if ($additionalTag && is_string($additionalTag)) {
            return [$tag, $additionalTag];
        }

        return $tag;
    }
}

if (!function_exists('model_cache_key')) {
    /**
     * Generate a unique cache key for the model using the primary key.
     *
     * @param Model $model
     * @return string
     */
    function model_cache_key(Model $model)
    {
        return "model_{$model->getTable()}_{$model->getKey()}";
    }
}

if (!function_exists('flush_model_cache')) {
    /**
     * Flush the model's tagged cache.
     *
     * @param Model $model
     * @return bool|mixed
     */
    function flush_model_cache(Model $model)
    {
        return is_cache_taggable(function () use ($model) {
            Cache::tags(model_cache_tag($model))->flush();
        });
    }
}

if (!function_exists('app_environment')) {
    /**
     * Get or check the current application environment.
     *
     * @param mixed $args
     * @return bool|string
     */
    function app_environment(...$args)
    {
        return app()->environment(...$args);
    }
}

if (!function_exists('app_name')) {
    function app_name()
    {
        $setting = Setting::whereName('app_name')->first();

        return $setting->value;
    }
}


if (!function_exists('app_debug_enabled')) {
    /**
     * Check if the app debug is enabled.
     *
     * @return bool
     */
    function app_debug_enabled()
    {
        return config('app.debug', false);
    }
}

if (!function_exists('now')) {
    /**
     * Get a Carbon instance for the current date and time.
     *
     * @param \DateTimeZone|string|null $tz
     *
     * @return \Carbon\Carbon
     */
    function now($tz = null)
    {
        return Carbon::now($tz);
    }
}

if (!function_exists('to_carbon')) {
    /**
     * Create a carbon instance from a string.
     *
     * @param string $time
     * @return \Carbon\Carbon
     */
    function to_carbon($time)
    {
        return Carbon::parse($time);
    }
}

if (!function_exists('ip')) {
    /**
     * Get the client IP address.
     *
     * @return string
     */
    function ip()
    {
        return request()->ip();
    }
}

if (!function_exists('array_has_all')) {
    /**
     * Check if an array contains all the searched array values.
     *
     * @param array $search The array values used to search
     * @param array $haystack The main array on which the search is performed
     * @return bool
     */
    function array_has_all(array $search, array $haystack)
    {
        if (empty($search)) {
            return false;
        }

        return !array_diff($search, $haystack);
    }
}

if (!function_exists('file_path')) {
    /**
     * Get the full file path given the folder path and file name.
     *
     * @param string $path
     * @param string $filename
     * @param string $folder The folder inside the path
     * @return string
     */
    function file_path($path, $filename, $folder = null)
    {
        return rtrim($path, '/') . ($folder ? "/{$folder}/" : '/') . $filename;
    }
}

if (!function_exists('folder_merge')) {
    /**
     * Get the full folder path after merging all the provided paths.
     *
     * @param array $folders The folders to merge
     * @return string
     */
    function folder_merge(...$folders)
    {
        return array_reduce($folders, function ($result, $folder) {
            return $result . trim($folder, '/') . '/';
        });
    }
}

if (!function_exists('role_middleware')) {
    /**
     * Generate the role middleware string.
     *
     * @param string|array $roles
     * @param bool $requireAll
     * @param string $middlewareName
     * @return string
     */
    function role_middleware($roles, $requireAll = false, $middlewareName = 'role')
    {
        $string = $middlewareName . ':' . implode('|', array_wrap($roles));

        return $requireAll ? $string . ',true' : $string;
    }
}

if (!function_exists('array_wrap')) {
    /**
     * If the given value is not an array, wrap it in one.
     *
     * @param  mixed  $value
     * @return array
     */
    function array_wrap($value)
    {
        return Arr::wrap($value);
    }
}

if (!function_exists('str_is')) {
    /**
     * Determine if a given string matches a given pattern.
     *
     * @param  string|array  $pattern
     * @param  string  $value
     * @return bool
     */
    function str_is($pattern, $value)
    {
        return Str::is($pattern, $value);
    }
}
if (!function_exists('array_only')) {
    /**
     * Get a subset of the items from the given array.
     *
     * @param  array  $array
     * @param  array|string  $keys
     * @return array
     */
    function array_only($array, $keys)
    {
        return Arr::only($array, $keys);
    }
}

if (!function_exists('perm_middleware')) {
    /**
     * Generate the permission middleware string.
     *
     * @param string|array $permissions
     * @param bool $requireAll
     * @param string $middlewareName
     * @return string
     */
    function perm_middleware($permissions, $requireAll = false, $middlewareName = 'permission')
    {
        $string = $middlewareName . ':' . implode('|', array_wrap($permissions));

        return $requireAll ? $string . ',true' : $string;
    }
}

if (!function_exists('admin_info')) {
    /**
     * Get the admin information.
     * Returns AdminInformation instance.
     *
     * @return AdminInformation
     */
    function admin_info()
    {
        return (new AdminInformation);
    }
}

if (!function_exists('limit_value')) {
    /**
     * Limit the given input value between the min and max value.
     *
     * @param mixed $value
     * @param mixed $min
     * @param mixed $max
     * @return mixed
     */
    function limit_value($value, $min, $max)
    {
        return min(max($value, $min), $max);
    }
}

if (!function_exists('array_to_object')) {
    /**
     * Convert an array to object.
     *
     * @param array $array
     * @param bool $recursive
     * @return object
     */
    function array_to_object(array $array, $recursive = true)
    {
        return json_decode(json_encode($array, $recursive ? JSON_FORCE_OBJECT : 0));
    }
}

if (!function_exists('object_to_array')) {
    /**
     * Convert an array to object.
     *
     * @param array $array
     * @param bool $recursive
     * @return object
     */
    function object_to_array($string)
    {
        if (get_magic_quotes_gpc()) {
            $string = stripslashes($string);
        }

        $contents = utf8_encode($string);
        $results = json_decode($contents);

        return $results;
    }
}

if (!function_exists('include_route_files')) {
    /**
     * Loops through a folder and requires all PHP files
     * Searches sub-directories as well.
     *
     * @param string $folder
     */
    function include_route_files($folder)
    {
        $path = base_path('routes' . DIRECTORY_SEPARATOR . $folder);
        $rdi = new recursiveDirectoryIterator($path);
        $it = new recursiveIteratorIterator($rdi);

        while ($it->valid()) {
            if (!$it->isDot() && $it->isFile() && $it->isReadable() && $it->current()->getExtension() === 'php') {
                require $it->key();
            }

            $it->next();
        }
    }
}

if (!function_exists('str_limit')) {
    /**
     * Limit the number of characters in a string.
     *
     * @param  string  $value
     * @param  int  $limit
     * @param  string  $end
     * @return string
     */
    function str_limit($value, $limit = 100, $end = '...')
    {
        return Str::limit($value, $limit, $end);
    }
}

if (!function_exists('get_line_string')) {
    /**
     * Get all of the given array except for a specified array of keys.
     *
     * @param  array  $array
     * @param  array|string  $keys
     * @return array
     */
    function get_line_string($pickup_lat, $pickup_lng, $drop_lat, $drop_lng)
    {
        $route = \App\Services\Maps\MapProviderFactory::active()->directions(
            (float) $pickup_lat,
            (float) $pickup_lng,
            (float) $drop_lat,
            (float) $drop_lng
        );

        if (! $route || blank($route->encodedPolyline)) {
            return null;
        }

        $poly_points = decode_polyline($route->encodedPolyline);

        if (count($poly_points) < 2) {
            return null;
        }
        $points = [];
        foreach ($poly_points as $key => $point) {
            $points[] = new Point($point[0], $point[1]);
        }

        return $poly_line_string = new LineString($points);
    }
}

if (!function_exists('get_relational_custom_filters')) {

    function get_relational_custom_filters($value, $relational_name, $column_name, $where = 'where', $date = false)
    {
        $customFilter = [];
        $customFilter['value'] = $value;
        $customFilter['relational_name'] = $relational_name;
        $customFilter['column_name'] = $column_name;
        $customFilter['operator'] = $where;
        return $customFilter;
    }
}


function generatePolygonCoordinates($centerLat, $centerLon, $radius, $numPoints)
{
    $coordinates = [];

    for ($i = 0; $i < $numPoints; $i++) {
        $angle = deg2rad($i * (360 / $numPoints)); // Calculate angle for each point
        $x = $centerLon + ($radius / 111.32) * cos($angle); // Convert km to degrees for longitude
        $y = $centerLat + ($radius / 111.32) * sin($angle); // Convert km to degrees for latitude

        // Add coordinates to the array
        $coordinates[] = ['latitude' => $y, 'longitude' => $x];
    }

    return $coordinates;
}


if (!function_exists('get_directions')) {
    /**
     * Provider-aware directions (Google / OSM / Mapbox).
     */
    function get_directions($pickup_lat, $pickup_lng, $drop_lat, $drop_lng)
    {
        $route = \App\Services\Maps\MapProviderFactory::active()->directions(
            (float) $pickup_lat,
            (float) $pickup_lng,
            (float) $drop_lat,
            (float) $drop_lng
        );

        if (! $route || blank($route->encodedPolyline)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot get polyline from active map provider',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'success',
            'points' => $route->encodedPolyline,
            'distance_in_km' => $route->distanceKm(),
            'distance_in_miles' => $route->distanceMiles(),
            'distance_in_meters' => $route->distanceMeters,
            'duration_in_mins' => $route->durationMinutes(),
            'duration_in_secs' => $route->durationSeconds,
            'provider' => \App\Services\Maps\MapProviderFactory::activeKey(),
        ]);
    }
}

if (!function_exists('get_directions_array')) {
    /**
     * Get all of the given array except for a specified array of keys.
     *
     * @param  array  $array
     * @param  array|string  $keys
     * @return array
     */
    function get_directions_array($pickup_lat, $pickup_lng, $drop_lat, $drop_lng)
    {
        $url = 'https://maps.googleapis.com/maps/api/directions/json?&origin=' . $pickup_lat . ',' . $pickup_lng . '&destination=' . $drop_lat . ',' . $drop_lng . '&sensor=false&key=' . get_map_settings('google_map_key');

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $result = curl_exec($ch);
        curl_close($ch);

        $encoded_result = json_decode($result);

        if (isset($encoded_result->status) && $encoded_result->status != "OK") {
            $error_message = isset($encoded_result->error_message) ? $encoded_result->error_message : "Unknown error";
            return response()->json(['success' => false, 'message' => $error_message . ' Cannot able to get Polyline from Google Map Api']);
        }
        else {
            $points = $encoded_result->routes[0]->overview_polyline->points;
            return $points;
        }
    }
}


/**
 * Custom helper functions.
 */
if (!function_exists('find_peak_zone')) {
    function find_peak_zone($lat, $lng, $time = null)
    {
        if ($lat === null || $lng === null) {
            return null; // or false
        }
        $point = new Point($lat, $lng);

        $query = PeakZone::wherecontains('coordinates', $point)->where('active', 1);

        if ($time) {
            $query->whereTime('start_time', '<=', $time)->whereTime('end_time', '>=', $time);
        }

        $zone = $query->first();

        return $zone;
    }
}

/**
 * Custom helper functions.
 */

if (!function_exists('find_zone')) {
    function find_zone($lat, $lng)
    {
        if ($lat === null || $lng === null) {
            return null; // or throw an exception
        }
        $point = new Point($lat, $lng);

        $zone = Zone::wherecontains('coordinates', $point)->whereHas('serviceLocation', function ($query) {
            $query->where('active', true);
        })->where('active', 1)->first();

        return $zone;
    }
}

/**
 * Custom helper functions.
 */
if (!function_exists('get_settings')) {
    function get_settings($key)
    {

        // return null;

        return Setting::whereName($key)->pluck('value')->first();
    }
}
if (!function_exists('get_payment_settings')) {
    function get_payment_settings($key)
    {
        // dd($key);
        return ThirdPartySetting::where('module', 'payment')->whereName($key)->pluck('value')->first();
    }
}

if (!function_exists('firebase_web_config')) {
    /**
     * Public Firebase web config (the same values the panel pages receive as `firebaseConfig`).
     * Safe to expose: it identifies the project, it does not grant access (the database rules do).
     */
    function firebase_web_config(): array
    {
        try {
            return [
                'apiKey' => get_firebase_settings('firebase_api_key'),
                'authDomain' => get_firebase_settings('firebase_auth_domain'),
                'databaseURL' => get_firebase_settings('firebase_database_url'),
                'projectId' => get_firebase_settings('firebase_project_id'),
                'storageBucket' => get_firebase_settings('firebase_storage_bucket'),
                'messagingSenderId' => get_firebase_settings('firebase_messaging_sender_id'),
                'appId' => get_firebase_settings('firebase_app_id'),
            ];
        } catch (\Throwable $e) {
            return []; // before installation / migrations
        }
    }
}

if (!function_exists('get_map_settings')) {
    function get_map_settings($key)
    {
        // dd($key);
        return ThirdPartySetting::where('module', 'map')->whereName($key)->pluck('value')->first();
    }
}
if (!function_exists('get_firebase_settings')) {
    function get_firebase_settings($key)
    {
        // dd($key);
        return ThirdPartySetting::where('module', 'firebase')->whereName($key)->pluck('value')->first();
    }
}

if (!function_exists('active_languages')) {
    function active_languages()
    {
        return Languages::where('active', true)->get();
    }
}

if (!function_exists('find_airport')) {
    function find_airport($lat, $lng)
    {

        if ($lat === null || $lng === null) {
            return null; // or false
        }
        $point = new Point($lat, $lng);

        $zone = Airport::companyKey()->wherecontains('coordinates', $point)->where('active', 1)->first();

        return $zone;
    }
}
if (!function_exists('get_converted_time')) {
    function get_converted_time($time, $timezone)
    {
        return Carbon::parse($time)->setTimezone($timezone)->format('jS M h:i A');
    }
}
if (!function_exists('get_converted_date')) {
    function get_converted_date($time, $timezone)
    {
        return Carbon::parse($time)->setTimezone($timezone)->format('d/m/Y');
    }
}




function getDistanceMatrixByOpenstreetMap($pick_lat, $pick_lng, $drop_lat, $drop_lng)
{
    $providerKey = \App\Services\Maps\MapProviderFactory::activeKey();
    if ($providerKey === \App\Services\Maps\MapProviderFactory::GOOGLE) {
        $providerKey = \App\Services\Maps\MapProviderFactory::OSM;
    }

    $matrix = \App\Services\Maps\MapProviderFactory::make($providerKey)->distanceMatrix(
        (float) $pick_lat,
        (float) $pick_lng,
        (float) $drop_lat,
        (float) $drop_lng
    );

    if (! $matrix) {
        return [
            'distance_in_meters' => 0,
            'distance_in_km' => 0,
            'distance_in_miles' => 0,
            'duration_in_mins' => 0,
            'duration_in_secs' => 0,
            'direction' => null,
        ];
    }

    return $matrix->toLegacyArray();
}

/**
 * Provider-aware distance/duration used by ride fare calculation.
 */
function get_provider_distance_matrix($pick_lat, $pick_lng, $drop_lat, $drop_lng, $traffic = false)
{
    $matrix = \App\Services\Maps\MapProviderFactory::active()->distanceMatrix(
        (float) $pick_lat,
        (float) $pick_lng,
        (float) $drop_lat,
        (float) $drop_lng,
        (bool) $traffic
    );

    if (! $matrix) {
        return null;
    }

    if ($matrix->legacyGoogleResponse) {
        return $matrix->legacyGoogleResponse;
    }

    return $matrix->toLegacyArray();
}


if (!function_exists('get_directions')) {
    /**
     * Get all of the given array except for a specified array of keys.
     *
     * @param  array  $array
     * @param  array|string  $keys
     * @return array
     */
    function get_directions($pickup_lat, $pickup_lng, $drop_lat, $drop_lng)
    {
        $url = 'https://maps.googleapis.com/maps/api/directions/json?';

        // Parameters for the API request
        $params = [
            'origin' => $pickup_lat . ',' . $pickup_lng,
            'destination' => $drop_lat . ',' . $drop_lng,
            'key' => get_settings('google_map_key_for_distance_matrix'),
        ];

        // Build the request URL
        $requestUrl = $url . http_build_query($params);

        // Send GET request to the Directions API
        $response = file_get_contents($requestUrl);

        // Decode JSON response
        $directionsData = json_decode($response, true);


        if ($directionsData['status'] != "OK") {
            $error_message = $directionsData['error_message'];
            return response()->json(['success' => false, 'message' => $error_message . ' Cannot get Polyline from Google Map API']);
        }
        else {

            // Get the first route
            $route = $directionsData['routes'][0];

            // Get the distance and duration from the first leg of the route
            $leg = $route['legs'][0];

            // Extract the distance and duration
            $distance = $leg['distance']['value'];

            $duration = $leg['duration']['value'];

            $distance_in_km = (float)number_format(($distance / 1000), 1);
            $distance_in_meters = ($distance);

            $distance_in_miles = (float)number_format(($distance / 1609.344), 1);

            $duration_in_mins = (int)number_format(($duration / 60));
            $duration_in_secs = (int)number_format($duration);

            $points = $directionsData['routes'][0]['overview_polyline']['points'];


            return response()->json(['success' => true, 'message' => 'success', 'distance_in_km' => $distance_in_km, 'distance_in_miles' => $distance_in_miles, 'distance_in_meters' => $distance_in_meters, 'duration_in_mins' => $duration_in_mins, 'duration_in_secs' => $duration_in_secs, 'points' => $points]);
        }
    }
}

if (!function_exists('custom_trans')) {
    function custom_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $filePath = public_path("lang/{$locale}/push_notifications.json");

        if (!file_exists($filePath)) {
            return $key; // Fallback to the key if the file does not exist
        }

        $translations = json_decode(file_get_contents($filePath), true);

        if (isset($translations[$key])) {
            $translation = $translations[$key];

            // Replace placeholders in the translation
            foreach ($replace as $search => $value) {
                $translation = str_replace(':' . $search, $value, $translation);
            }

            return $translation;
        }

        return $key; // Fallback to the key if the translation does not exist
    }
}

if (!function_exists('custom_remarks_trans')) {
    function custom_remarks_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $filePath = public_path("lang/{$locale}/wallet_remarks.json");

        if (!file_exists($filePath)) {
            return $key; // Fallback to the key if the file does not exist
        }
        $translations = json_decode(file_get_contents($filePath), true);

        if (isset($translations[$key])) {
            $translation = $translations[$key];

            // Replace placeholders in the translation
            foreach ($replace as $search => $value) {
                $translation = str_replace(':' . $search, $value, $translation);
            }

            return $translation;
        }

        return $key; // Fallback to the key if the translation does not exist
    }
}

if (!function_exists('custom_status_trans')) {
    function custom_status_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $filePath = public_path("lang/{$locale}/view_pages_3.json");

        if (!file_exists($filePath)) {
            return $key; // Fallback to the key if the file does not exist
        }
        $translations = json_decode(file_get_contents($filePath), true);

        if (isset($translations[$key])) {
            $translation = $translations[$key];

            // Replace placeholders in the translation
            foreach ($replace as $search => $value) {
                $translation = str_replace(':' . $search, $value, $translation);
            }

            return $translation;
        }

        return $key; // Fallback to the key if the translation does not exist
    }
}

if (!function_exists('custom_invoice_trans')) {
    function custom_invoice_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $filePath = public_path("lang/{$locale}/invoice_translation.json");

        if (!file_exists($filePath)) {
            return $key; // Fallback to the key if the file does not exist
        }
        $translations = json_decode(file_get_contents($filePath), true);

        if (isset($translations[$key])) {
            $translation = $translations[$key];

            // Replace placeholders in the translation
            foreach ($replace as $search => $value) {
                $translation = str_replace(':' . $search, $value, $translation);
            }

            return $translation;
        }

        return $key; // Fallback to the key if the translation does not exist
    }
}

if (!function_exists('default_language')) {
    function default_language()
    {
        $default_language = Languages::where('default_status', 1)->first();

        return $default_language;
    }
}


if (!function_exists('check_code_format')) {
    function check_code_format($code)
    {
        if (!preg_match('/^([a-f0-9]{8})-(([a-f0-9]{4})-){3}([a-f0-9]{12})$/i', $code)) {
            $response = array("success" => false, "message" => "Invalid Purchase Code");
            return $response;
        }
        else {
            $response = array("success" => true);
            return $response;
        }
    }
}


if (!function_exists('get_user_locations')) {
    function get_user_locations($user)
    {
        if (!$user) {
            return [];
        }

        if ($user->hasRole('super-admin')) {
            if ($user->admin()->exists()) {
                if ($user->admin->serviceLocationDetail()->exists()) {
                    $service_location = ServiceLocation::where('active', true)->where('id', $user->admin->service_location_id)->get();
                }
                else {
                    $service_location = ServiceLocation::where('active', true)->get();
                }
            }
        }
        elseif ($user->owner()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->owner->service_location_id)->get();
        }
        elseif (get_settings('dispatcher-addons') == 1 && !empty($user->agent) &&$user->agent()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->agent->service_location_id)->get();
        }
        elseif (get_settings('franchise-addons') == 1 && !empty($user->franchise) && $user->franchise()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->franchise->zoneDetail->serviceLocation->id)->get();
        }
        else {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->admin->service_location_id)->get();
        }

        return $service_location;
    }
}

if (!function_exists('get_user_location_ids')) {
    function get_user_location_ids($user)
    {
        if (!$user) {
            return [];
        }
        if ($user->admin()->exists()) {
            if ($user->admin->serviceLocationDetail()->exists()) {
                $service_location = ServiceLocation::where('active', true)->where('id', $user->admin->service_location_id)->pluck('id');
            }
            else {
                $service_location = ServiceLocation::pluck('id');
            }
        }
        elseif ($user->owner()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->owner->service_location_id)->pluck('id');
        }
        elseif (get_settings('dispatcher-addons') == 1 && !empty($user->agent) &&$user->agent()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->agent->service_location_id)->pluck('id');
        }
        elseif (get_settings('franchise-addons') == 1 && !empty($user->franchise) && $user->franchise()->exists()) {
            $service_location = ServiceLocation::where('active', true)->where('id', $user->franchise->zoneDetail->serviceLocation->id)->pluck('id');
        }
        else {
            $service_location = [];
        }

        return $service_location;
    }
}
if (!function_exists('decode_polyline')) {
    function decode_polyline($polyline)
    {
        if (!$polyline) {
            return [];
        }

        $points = [];
        $index = 0;
        $len = strlen($polyline);
        $lat = 0;
        $lng = 0;

        while ($index < $len) {
            $b = 0;
            $shift = 0;
            $result = 0;
            do {
                if ($index >= $len)
                    break;
                $b = ord($polyline[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dlat = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lat += $dlat;

            $shift = 0;
            $result = 0;
            do {
                if ($index >= $len)
                    break;
                $b = ord($polyline[$index++]) - 63;
                $result |= ($b & 0x1f) << $shift;
                $shift += 5;
            } while ($b >= 0x20);
            $dlng = (($result & 1) ? ~($result >> 1) : ($result >> 1));
            $lng += $dlng;

            $points[] = [($lat / 1E5), ($lng / 1E5)];
        }

        return $points;
    }
}

if (!function_exists('haversineDistance')) {
    function haversineDistance($point1, $point2)
    {
        [$lat1, $lng1] = $point1;
        [$lat2, $lng2] = $point2;

        $earthRadius = 6371000; // meters

        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $a = sin($latDelta / 2) ** 2 +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lngDelta / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
if (!function_exists('custom_api_trans')) {
    function custom_api_trans($key, $replace = [], $locale = null)
    {
        $locale = $locale ?: app()->getLocale();
        $files = [
            public_path("lang/{$locale}/success_messages.json"),
            public_path("lang/{$locale}/error_messages.json"),
            public_path("lang/en/success_messages.json"),
            public_path("lang/en/error_messages.json"),
        ];

        foreach ($files as $filePath) {
            if (!file_exists($filePath)) {
                continue;
            }

            $translations = json_decode(file_get_contents($filePath), true);

            if (is_array($translations) && isset($translations[$key])) {
                $translation = $translations[$key];

                foreach ($replace as $search => $value) {
                    $translation = str_replace(':' . $search, $value, $translation);
                }

                return $translation;
            }
        }

        return $key;
    }
}
