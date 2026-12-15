<?php

namespace Modules\Ecommerce\Config;

class Settings
{
    public const CATEGORY = 'ecommerce_settings';

    /**
     * All Ecommerce settings: name => [field, value, option_value?]
     *
     * Delivery itself (pricing, pool, driver pay, COD ledger) belongs to the Courier module and
     * is configured there; only marketplace rules live here.
     *
     * @return array<string, array{field: string, value: string, option_value?: string|null}>
     */
    public static function definitions(): array
    {
        return [
            // General
            'ecommerce-addon' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce-user-web-addon' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_show_on_user_app' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Seller onboarding (admin approval + documents; flip self-registration/auto-approve to open it up)
            'allow_ecommerce_store_self_registration' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_auto_approve_store_owner' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_auto_approve_store_branch' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Tax & commission
            'service_tax_for_ecommerce' => [
                'field' => 'text',
                'value' => '0',
            ],
            'ecommerce_default_commission_percent' => [
                'field' => 'text',
                'value' => '10',
            ],
            // Customer fees: a convenience fee added to every order (a fixed amount, or a % of the items), split over the
            // seller shares; it is platform revenue. The minimum order is on one seller's items; a seller can set their own.
            'ecommerce_convenience_fee' => [
                'field' => 'text',
                'value' => '0',
            ],
            'ecommerce_convenience_fee_type' => [
                'field' => 'select',
                'value' => 'fixed',
                'option_value' => '{"fixed":"fixed","percent":"percent"}',
            ],
            'ecommerce_minimum_order_value' => [
                'field' => 'text',
                'value' => '0',
            ],
            // Customers give the courier a code at the door. Off: delivery is completed without one.
            'ecommerce_delivery_code_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Delivery estimates shown on a package: minutes a seller is given to confirm before the clock for packing starts,
            // and how much longer the road is than the straight line.
            'ecommerce_estimate_confirm_mins' => [
                'field' => 'text',
                'value' => '30',
            ],
            'ecommerce_estimate_road_factor' => [
                'field' => 'text',
                'value' => '1.3',
            ],
            // Returns
            'ecommerce_default_return_window_days' => [
                'field' => 'text',
                'value' => '7',
            ],
            // Hours a seller has to answer a change-of-mind return before it is approved on their silence.
            'ecommerce_return_decision_hours' => [
                'field' => 'text',
                'value' => '48',
            ],
            // Days after a returned parcel reaches the seller before the refund is released without their inspection.
            'ecommerce_return_auto_release_days' => [
                'field' => 'text',
                'value' => '3',
            ],
            // Days a customer has to appeal a rejected return to an admin.
            'ecommerce_return_appeal_days' => [
                'field' => 'text',
                'value' => '3',
            ],
            // Seller payouts: days after delivery before a sale counts toward a payout, and the smallest batch.
            'ecommerce_payout_hold_days' => [
                'field' => 'text',
                'value' => '3',
            ],
            'ecommerce_minimum_payout_amount' => [
                'field' => 'text',
                'value' => '500',
            ],
            // Return abuse: a customer whose returns exceed this share of their recent deliveries has change-of-mind
            // returns reviewed by support instead of waiting for the seller.
            'ecommerce_return_abuse_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_return_abuse_threshold_percent' => [
                'field' => 'text',
                'value' => '40',
            ],
            'ecommerce_return_abuse_min_deliveries' => [
                'field' => 'text',
                'value' => '5',
            ],
            'ecommerce_return_abuse_days' => [
                'field' => 'text',
                'value' => '90',
            ],
            // Most returns one customer may have open at once.
            'ecommerce_max_open_returns' => [
                'field' => 'text',
                'value' => '5',
            ],
            // Cash on delivery limits: new customers (fewer than N delivered orders) may pay cash only up to an amount, and
            // customers who failed N deliveries by their own doing in the last D days cannot pay cash for a while.
            'ecommerce_cod_limits_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_cod_new_customer_orders' => [
                'field' => 'text',
                'value' => '3',
            ],
            'ecommerce_cod_new_customer_limit' => [
                'field' => 'text',
                'value' => '2000',
            ],
            'ecommerce_cod_block_failures' => [
                'field' => 'text',
                'value' => '2',
            ],
            'ecommerce_cod_block_days' => [
                'field' => 'text',
                'value' => '30',
            ],
            // Orders
            'ecommerce_seller_confirm_hours' => [
                'field' => 'text',
                'value' => '12',
            ],
            // Minutes a customer has to finish an online payment before the unpaid order is released.
            'ecommerce_order_auto_cancel_mins' => [
                'field' => 'text',
                'value' => '15',
            ],
            // Delivery by the Courier module.
            'ecommerce_use_courier' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Delivery time shown on the product page: packing time + travel (minutes per km) + a pick-up / hand-over buffer.
            'ecommerce_eta_minutes_per_km' => [
                'field' => 'text',
                'value' => '4',
            ],
            'ecommerce_eta_buffer_mins' => [
                'field' => 'text',
                'value' => '30',
            ],
            // Minutes a courier job for a packed order is offered to drivers before an admin is alerted.
            'ecommerce_courier_pool_minutes' => [
                'field' => 'text',
                'value' => '30',
            ],
            'ecommerce_auto_accept_orders_default' => [
                'field' => 'select',
                'value' => '0',
                'option_value' => '{"yes":1,"no":0}',
            ],
            'ecommerce_store_notifications_enabled' => [
                'field' => 'select',
                'value' => '1',
                'option_value' => '{"yes":1,"no":0}',
            ],
            // Stock
            'ecommerce_low_stock_threshold' => [
                'field' => 'text',
                'value' => '5',
            ],
            // Payouts: seller is paid after delivery + hold, and never while a return is open
            'ecommerce_payout_hold_days' => [
                'field' => 'text',
                'value' => '3',
            ],
            'ecommerce_store_payout_schedule' => [
                'field' => 'select',
                'value' => 'weekly',
                'option_value' => '{"daily":"daily","weekly":"weekly","manual":"manual"}',
            ],
            'ecommerce_minimum_payout_amount' => [
                'field' => 'text',
                'value' => '500',
            ],
            // Fulfilment (Courier)
            'ecommerce_parcel_size_rule' => [
                'field' => 'select',
                'value' => 'largest',
                'option_value' => '{"largest":"largest","total_weight":"total_weight"}',
            ],
            'ecommerce_failed_delivery_default' => [
                'field' => 'select',
                'value' => 'return_to_seller',
                'option_value' => '{"return_to_seller":"return_to_seller"}',
            ],
        ];
    }

    /**
     * Setting names managed by the Ecommerce settings UI.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(static::definitions());
    }
}
