<?php

namespace Modules\Grocery\Config;

class Settings
{
    public const CATEGORY = 'grocery_settings';

    /**
     * All Grocery settings: name => [field, value, option_value?]
     *
     * Note: driver COD/cash-settlement settings (food_cod_*) are shared platform-wide
     * (see App\Models\Driver\Cod) and are NOT duplicated here — Grocery orders use the
     * same driver cash ledger/balance as every other vertical.
     *
     * @return array<string, array{field: string, value: string, option_value?: string|null}>
     */
    public static function definitions(): array
    {
        return [
            // General
            'grocery-delivery-addon' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery-delivery-user-web-addon' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_show_on_user_app' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_show_on_driver_app' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'allow_grocery_store_self_registration' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Tax & commission
            'service_tax_for_grocery' => [
                'field' => 'text',
                'value' => '30',
            ],
            'admin_commission_type_for_grocery_store' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'admin_commission_for_grocery_store' => [
                'field' => 'text',
                'value' => '10',
            ],
            // Delivery fee defaults
            'grocery_default_delivery_fee_type' => [
                'field' => 'select',
                'value' => 'flat',
                'option_value' => '{"flat":"flat","distance":"distance","both":"both"}',
            ],
            'grocery_default_delivery_fee_flat' => [
                'field' => 'text',
                'value' => '40',
            ],
            'grocery_default_delivery_fee_per_km' => [
                'field' => 'text',
                'value' => '10',
            ],
            'grocery_default_delivery_fee_base_distance' => [
                'field' => 'text',
                'value' => '2',
            ],
            'grocery_delivery_fee_surge_enabled' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_delivery_fee_surge_multiplier' => [
                'field' => 'text',
                'value' => '1.0',
            ],
            'grocery_default_delivery_radius_km' => [
                'field' => 'text',
                'value' => '10',
            ],
            'grocery_default_minimum_order_value' => [
                'field' => 'text',
                'value' => '100',
            ],
            // Order fees
            'grocery_convenience_fee' => [
                'field' => 'text',
                'value' => '0',
            ],
            'grocery_convenience_fee_type' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'grocery_fail_contact_seconds' => [
                'field' => 'text',
                'value' => '360',
            ],
            'grocery_cancellation_fee' => [
                'field' => 'text',
                'value' => '0',
            ],
            'grocery_cancellation_fee_type' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'grocery_cancel_free_seconds' => [
                'field' => 'text',
                'value' => '90',
            ],
            'grocery_cancel_soft_after_accept_seconds' => [
                'field' => 'text',
                'value' => '120',
            ],
            'grocery_cancel_driver_comp_assigned' => [
                'field' => 'text',
                'value' => '20',
            ],
            'grocery_cancel_driver_comp_arrived' => [
                'field' => 'text',
                'value' => '40',
            ],
            // Order rules
            'grocery_order_auto_cancel_mins' => [
                'field' => 'text',
                'value' => '15',
            ],
            'grocery_store_notifications_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_pos_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_auto_accept_orders_default' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_auto_approve_store_owner' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_auto_approve_store_branch' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'grocery_driver_assign_when' => [
                'field' => 'select',
                'value' => 'ready',
                'option_value' => '{"ready":"ready","accepted":"accepted"}',
            ],
            'grocery_order_otp_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Driver commission
            'grocery_admin_commission_from_driver' => [
                'field' => 'text',
                'value' => '0',
            ],
            'grocery_admin_commission_type_from_driver' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            // Payouts
            'grocery_store_payout_schedule' => [
                'field' => 'select',
                'value' => 'weekly',
                'option_value' => '{"daily":"daily","weekly":"weekly","manual":"manual"}',
            ],
            'grocery_minimum_payout_amount' => [
                'field' => 'text',
                'value' => '500',
            ],
            'grocery_delivery_fee_platform_share' => [
                'field' => 'text',
                'value' => '20',
            ],
            'grocery_delivery_fee_driver_share' => [
                'field' => 'text',
                'value' => '80',
            ],
            'grocery_driver_search_radius_km' => [
                'field' => 'text',
                'value' => '5',
            ],
            'grocery_driver_search_max_attempts' => [
                'field' => 'text',
                'value' => '3',
            ],
            'grocery_no_driver_hold_minutes' => [
                'field' => 'text',
                'value' => '30',
            ],
        ];
    }

    /**
     * Setting names managed by the Grocery settings UI.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(static::definitions());
    }
}
