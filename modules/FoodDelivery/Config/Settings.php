<?php

namespace Modules\FoodDelivery\Config;

class Settings
{
    public const CATEGORY = 'food_delivery_settings';

    /**
     * All food delivery settings: name => [field, value, option_value?]
     *
     * @return array<string, array{field: string, value: string, option_value?: string|null}>
     */
    public static function definitions(): array
    {
        return [
            // General
            'food-delivery-addon' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food-delivery-user-web-addon' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_show_on_user_app' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_show_on_driver_app' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'allow_store_self_registration' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_default_preparation_time_mins' => [
                'field' => 'text',
                'value' => '30',
            ],
            // Tax & commission
            'service_tax_for_food' => [
                'field' => 'text',
                'value' => '30',
            ],
            'admin_commission_type_for_store' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'admin_commission_for_store' => [
                'field' => 'text',
                'value' => '15',
            ],
            'admin_commission_type_from_customer' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'admin_commission_from_customer' => [
                'field' => 'text',
                'value' => '0',
            ],
            // Delivery fee defaults
            'food_default_delivery_fee_type' => [
                'field' => 'select',
                'value' => 'flat',
                'option_value' => '{"flat":"flat","distance":"distance","both":"both"}',
            ],
            'food_default_delivery_fee_flat' => [
                'field' => 'text',
                'value' => '40',
            ],
            'food_default_delivery_fee_per_km' => [
                'field' => 'text',
                'value' => '10',
            ],
            'food_default_delivery_fee_base_distance' => [
                'field' => 'text',
                'value' => '2',
            ],
            'food_delivery_fee_surge_enabled' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_delivery_fee_surge_multiplier' => [
                'field' => 'text',
                'value' => '1.0',
            ],
            'food_default_delivery_radius_km' => [
                'field' => 'text',
                'value' => '5',
            ],
            'food_default_minimum_order_value' => [
                'field' => 'text',
                'value' => '100',
            ],
            // Order fees
            'food_convenience_fee' => [
                'field' => 'text',
                'value' => '0',
            ],
            'food_convenience_fee_type' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'food_cancellation_fee' => [
                'field' => 'text',
                'value' => '0',
            ],
            'food_cancellation_fee_type' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            'food_cancel_free_seconds' => [
                'field' => 'text',
                'value' => '90',
            ],
            'food_cancel_soft_after_accept_seconds' => [
                'field' => 'text',
                'value' => '120',
            ],
            'food_cancel_driver_comp_assigned' => [
                'field' => 'text',
                'value' => '20',
            ],
            'food_cancel_driver_comp_arrived' => [
                'field' => 'text',
                'value' => '40',
            ],
            'food_cancel_v2_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_fail_contact_seconds' => [
                'field' => 'text',
                'value' => '360',
            ],
            // Order rules
            'food_order_auto_cancel_mins' => [
                'field' => 'text',
                'value' => '15',
            ],
            'food_store_notifications_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_auto_accept_orders_default' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_auto_approve_store_owner' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_auto_approve_store_branch' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_driver_assign_when' => [
                'field' => 'select',
                'value' => 'ready',
                'option_value' => '{"ready":"ready","accepted":"accepted"}',
            ],
            'food_order_otp_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_pos_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Driver commission
            'food_admin_commission_from_driver' => [
                'field' => 'text',
                'value' => '0',
            ],
            'food_admin_commission_type_from_driver' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"percentage":1,"fixed":0}',
            ],
            // Payouts
            'food_store_payout_schedule' => [
                'field' => 'select',
                'value' => 'weekly',
                'option_value' => '{"daily":"daily","weekly":"weekly","manual":"manual"}',
            ],
            'food_minimum_payout_amount' => [
                'field' => 'text',
                'value' => '500',
            ],
            'food_delivery_fee_platform_share' => [
                'field' => 'text',
                'value' => '20',
            ],
            'food_delivery_fee_driver_share' => [
                'field' => 'text',
                'value' => '80',
            ],
            'food_driver_search_radius_km' => [
                'field' => 'text',
                'value' => '5',
            ],
            'food_driver_search_max_attempts' => [
                'field' => 'text',
                'value' => '3',
            ],
            'food_no_driver_hold_minutes' => [
                'field' => 'text',
                'value' => '30',
            ],
            // COD cash settlement
            'food_cod_settlement_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_cod_outstanding_limit' => [
                'field' => 'text',
                'value' => '2000',
            ],
            'food_cod_settlement_cycle' => [
                'field' => 'select',
                'value' => 'weekly',
                'option_value' => '{"daily":"daily","weekly":"weekly"}',
            ],
            'food_cod_reminder_hours' => [
                'field' => 'text',
                'value' => '24',
            ],
            'food_cod_auto_wallet_deduct' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_cod_block_on_limit' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'food_cod_credit_earnings_to_wallet' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
        ];
    }

    /**
     * Setting names managed by the food settings UI.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(static::definitions());
    }
}
