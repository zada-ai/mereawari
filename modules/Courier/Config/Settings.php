<?php

namespace Modules\Courier\Config;

class Settings
{
    public const CATEGORY = 'courier_settings';

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    /**
     * All Courier settings: name => [field, value, option_value?]
     *
     * Driver COD/cash-settlement settings are shared platform-wide and not duplicated here.
     *
     * @return array<string, array{field: string, value: string, option_value?: string|null}>
     */
    public static function definitions(): array
    {
        $yesNo = '{"yes":1,"no":0}';

        return [
            'courier-delivery-addon' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_show_on_driver_app' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_show_on_user_app' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],

            // Pool dispatch
            'courier_default_dispatch_mode' => ['field' => 'text', 'value' => 'pool'],
            'courier_pool_radius_km' => ['field' => 'text', 'value' => '5'],
            'courier_pool_max_radius_km' => ['field' => 'text', 'value' => '20'],
            'courier_pool_expiry_minutes' => ['field' => 'text', 'value' => '15'],
            // Unclaimed jobs reach further out every N minutes, by this many km, up to the maximum radius.
            'courier_pool_radius_step_km' => ['field' => 'text', 'value' => '5'],
            'courier_pool_widen_after_minutes' => ['field' => 'text', 'value' => '5'],
            'courier_max_active_jobs_per_driver' => ['field' => 'text', 'value' => '5'],

            // Release: free if released within this window after claiming and before any pickup.
            'courier_release_free_window_minutes' => ['field' => 'text', 'value' => '5'],
            'courier_release_penalty_amount' => ['field' => 'text', 'value' => '0'],

            // Job limits
            'courier_max_stops_per_job' => ['field' => 'text', 'value' => '10'],
            'courier_max_parcels_per_job' => ['field' => 'text', 'value' => '20'],

            // Default proof of delivery (per-job values override these)
            'courier_default_pod_photo' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_default_pod_otp' => ['field' => 'select', 'value' => '0', 'option_value' => $yesNo],
            'courier_default_pod_signature' => ['field' => 'select', 'value' => '0', 'option_value' => $yesNo],

            // Straight-line km are multiplied by this to approximate road distance until a routing API is wired in.
            // Push "new job" nudges to eligible online drivers in the job's service location.
            'courier_push_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_push_max_drivers' => ['field' => 'text', 'value' => '50'],
            'courier_push_cooldown_minutes' => ['field' => 'text', 'value' => '3'],
            // When a job completes but some parcels did not arrive, refund the customer the charges
            // that belong to those parcels (their size add-on and extra-stop fee, plus tax on those).
            'courier_partial_refund_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],

            // Goods cash collected from recipients is paid to the sender's wallet after this many hours
            // (time to raise a dispute). 0 = straight away.
            'courier_cod_payout_hold_hours' => ['field' => 'text', 'value' => '24'],

            // "I've arrived" is checked against the phone's GPS. soft = always accepted but recorded as
            // verified / unverified (fees that depend on arriving need a verified one); strict = refused
            // when the driver is not at the stop.
            'courier_arrival_enforcement' => ['field' => 'text', 'value' => 'soft'],
            'courier_arrival_radius_m' => ['field' => 'text', 'value' => '150'],
            'courier_arrival_max_accuracy_m' => ['field' => 'text', 'value' => '200'],

            // Paid to a driver who turned up to a job that then failed for a customer-side reason,
            // as a percentage of their normal share for that job. The platform bears it (the customer is refunded).
            'courier_callout_fee_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_callout_fee_percent' => ['field' => 'text', 'value' => '50'],
            // Most call-out fees one driver can be paid in a rolling 24 hours (0 = no limit).
            'courier_callout_max_per_day' => ['field' => 'text', 'value' => '3'],
            // Charged to a customer who cancels after a driver has taken the job (wallet jobs only; kept out of the refund).
            'courier_cancel_fee_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_cancel_fee_percent' => ['field' => 'text', 'value' => '20'],
            'courier_cancel_fee_min' => ['field' => 'text', 'value' => '0'],
            'courier_cancel_fee_max' => ['field' => 'text', 'value' => '0'],
            'courier_cancel_free_minutes' => ['field' => 'text', 'value' => '2'],
            'courier_use_routing_api' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_distance_factor' => ['field' => 'text', 'value' => '1.3'],
            // Customers must book from inside a service zone (admins/dispatchers are not restricted).
            'courier_require_service_zone' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_service_tax_percent' => ['field' => 'text', 'value' => '0'],
            // Shareable no-login tracking link (/track/{token}). Closed jobs stop being viewable after this many days (0 = never).
            'courier_public_tracking_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_tracking_expiry_days' => ['field' => 'text', 'value' => '7'],
            // Parcels that could not be delivered for a customer-side reason come back to the sender as a return
            // job. The fee is a percent of the delivery fare (scaled by the share of parcels returning).
            'courier_return_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_return_fee_percent' => ['field' => 'text', 'value' => '50'],
            'courier_return_fee_min' => ['field' => 'text', 'value' => '0'],
            // Push notifications to the customer as their parcel moves (placed, driver assigned, delivered, ...).
            'courier_customer_notifications_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            // Customers must pick a reason when they cancel (off: a reason is optional, so older apps keep working).
            'courier_cancel_reason_required' => ['field' => 'select', 'value' => '0', 'option_value' => $yesNo],
            // Problem reports on delivered jobs: on/off, how many days after delivery, and whether an approved refund
            // may be charged to the driver (off: the platform bears it).
            'courier_dispute_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_dispute_window_days' => ['field' => 'text', 'value' => '7'],
            'courier_dispute_charge_driver' => ['field' => 'select', 'value' => '0', 'option_value' => $yesNo],
            // Online (gateway) payment, offered when at least one payment gateway is on. A job nobody has paid for within
            // this many minutes is cancelled.
            'courier_online_payment_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_unpaid_cancel_minutes' => ['field' => 'text', 'value' => '15'],
            // Tips are paid from the customer's wallet and go 100% to the driver. Cap 0 = no cap.
            'courier_tips_enabled' => ['field' => 'select', 'value' => '1', 'option_value' => $yesNo],
            'courier_tip_presets' => ['field' => 'text', 'value' => '10,20,50'],
            'courier_tip_max_amount' => ['field' => 'text', 'value' => '1000'],
        ];
    }
}
