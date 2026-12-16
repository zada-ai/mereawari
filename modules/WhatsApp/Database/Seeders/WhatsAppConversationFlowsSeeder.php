<?php

namespace Modules\WhatsApp\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\WhatsApp\Models\ConversationFlow;
use Modules\WhatsApp\Models\ConversationStep;

class WhatsAppConversationFlowsSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedOnboardingFlow();
        $this->seedRoot();
        $this->seedTaxiFlow();
        $this->seedDeliveryFlow();
        $this->seedRatingFlow();
    }

    /**
     * Upserts steps by (flow_id, key) instead of delete+recreate, so step ids stay stable across
     * re-seeds. This matters because `conversation_step_translations` (admin-entered, non-base-
     * language content — see the Flow Editor) is foreign-keyed to `conversation_step_id` with
     * cascade delete: recreating steps with new ids would silently wipe all translations on every
     * `whatsapp:seed-flows` run. Note this still overwrites base/default-language content (prompt,
     * validation_rules, action_config) from the definitions below — the seeder remains the source
     * of truth for base text and flow wiring; only non-base translations persist independently.
     *
     * @param  list<array<string, mixed>>  $steps
     */
    protected function applySteps(ConversationFlow $flow, array $steps): void
    {
        $definedKeys = array_column($steps, 'key');
        $defaults = [
            'type' => 'message',
            'prompt' => null,
            'template_name' => null,
            'validation_rules' => null,
            'next_step_key' => null,
            'action_code' => null,
            'action_config' => null,
            'branches' => null,
            'sort' => 0,
        ];

        foreach ($steps as $step) {
            // Merge over full defaults (not just the step's own keys) so stale fields from a
            // previous version of this step definition are cleared, mirroring the old
            // delete+recreate behavior while keeping the row's id stable.
            $attributes = array_merge($defaults, $step, ['flow_id' => $flow->id]);

            ConversationStep::query()->updateOrCreate(
                ['flow_id' => $flow->id, 'key' => $step['key']],
                $attributes
            );
        }

        ConversationStep::query()
            ->where('flow_id', $flow->id)
            ->whereNotIn('key', $definedKeys)
            ->forceDelete();
    }

    /**
     * Runs once per brand-new session (see WhatsAppSessionService::resolveOrCreate()) and is
     * re-enterable anytime via the "language" keyword (see ConversationEngine::handle()).
     * Language options are sourced dynamically from the active `languages` table, not hardcoded
     * here, so it stays in sync with the admin Languages page.
     */
    protected function seedOnboardingFlow(): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => 'onboarding', 'version' => 1],
            [
                'name' => 'Onboarding: Language selection',
                'is_active' => true,
                'description' => 'Choose a language on first contact, or anytime via the "language" keyword.',
            ]
        );

        $steps = [
            [
                'key' => 'ask_language',
                'type' => 'action',
                'action_code' => 'list_languages',
                'action_config' => ['skip_to' => 'apply_language'],
                'next_step_key' => 'select_language',
                'sort' => 1,
            ],
            [
                'key' => 'select_language',
                'type' => 'ask',
                'prompt' => 'Which language would you like to use?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'language_choice',
                    'error' => 'Please choose a language from the list.',
                ],
                'next_step_key' => 'apply_language',
                'sort' => 2,
            ],
            [
                'key' => 'apply_language',
                'type' => 'action',
                'action_code' => 'apply_language',
                'sort' => 3,
            ],
        ];

        $this->applySteps($flow, $steps);
    }

    /**
     * Triggered by WhatsAppRideNotifier right after the ride-completed message — not reachable
     * via a keyword or menu button. Asks the customer to rate their driver, 1-5 stars.
     */
    protected function seedRatingFlow(): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => 'rating', 'version' => 1],
            [
                'name' => 'Post-ride rating',
                'is_active' => true,
                'description' => 'Asks the customer to rate the driver after a completed ride.',
            ]
        );

        $steps = [
            [
                'key' => 'ask_rating',
                'type' => 'action',
                'action_code' => 'prompt_rating',
                'next_step_key' => 'select_rating',
                'sort' => 1,
            ],
            [
                'key' => 'select_rating',
                'type' => 'ask',
                'prompt' => 'How was your ride? Please rate 1-5.',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'rating_choice',
                    'error' => 'Please pick a rating from the list.',
                ],
                'next_step_key' => 'submit_rating',
                'sort' => 2,
            ],
            [
                'key' => 'submit_rating',
                'type' => 'action',
                'action_code' => 'submit_rating',
                'action_config' => ['retry_step' => 'ask_rating'],
                'sort' => 3,
            ],
        ];

        $this->applySteps($flow, $steps);
    }

    protected function seedRoot(): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => 'root', 'version' => 1],
            [
                'name' => 'Root Welcome',
                'is_active' => true,
                'description' => 'Welcome + intent menu',
            ]
        );

        $steps = [
            [
                'key' => 'welcome',
                'type' => 'message',
                'prompt' => 'Welcome! I can help you book a taxi or a delivery. Reply status to track a ride.',
                'next_step_key' => 'intent_menu',
                'sort' => 1,
            ],
            [
                'key' => 'intent_menu',
                'type' => 'ask',
                'prompt' => 'Please choose a service or type taxi / delivery.',
                'validation_rules' => ['type' => 'text', 'variable' => 'raw_intent', 'error' => 'Please reply with taxi or delivery.'],
                'next_step_key' => 'detect_intent',
                'action_config' => [
                    'buttons' => [
                        ['id' => 'taxi', 'title' => 'Taxi'],
                        ['id' => 'delivery', 'title' => 'Delivery'],
                    ],
                ],
                'sort' => 2,
            ],
            [
                'key' => 'detect_intent',
                'type' => 'action',
                'prompt' => null,
                'action_code' => 'detect_intent',
                'action_config' => [
                    'fallback_step' => 'intent_menu',
                    'fallback_message' => 'Please reply with taxi or delivery.',
                ],
                'sort' => 3,
            ],
        ];

        $this->applySteps($flow, $steps);
    }

    protected function seedTaxiFlow(): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => 'taxi', 'version' => 1],
            [
                'name' => 'Taxi Booking',
                'is_active' => true,
                'description' => 'Taxi booking conversation: service menu (Ride Now / Rental), each with a Ride Now / Schedule for Later choice',
            ]
        );

        $steps = [
            // ---- Service menu ----
            [
                'key' => 'intro',
                'type' => 'message',
                'prompt' => "Let's book a taxi.",
                'next_step_key' => 'ask_service',
                'sort' => 1,
            ],
            [
                'key' => 'ask_service',
                'type' => 'action',
                'action_code' => 'list_taxi_services',
                'next_step_key' => 'select_service',
                'sort' => 2,
            ],
            [
                'key' => 'select_service',
                'type' => 'ask',
                'prompt' => 'Please choose a service.',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'service_type',
                    'error' => 'Please choose a service from the list.',
                ],
                'next_step_key' => 'route_service',
                'sort' => 3,
            ],
            [
                'key' => 'route_service',
                'type' => 'action',
                'action_code' => 'route_service',
                'sort' => 4,
            ],

            // ---- Normal (Ride Now) path ----
            [
                'key' => 'ask_pickup',
                'type' => 'ask',
                'prompt' => 'Please share your pickup location (send a location pin or type an address).',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'pickup',
                    'error' => 'Please send a location pin or type a pickup address.',
                ],
                'next_step_key' => 'normalize_pickup',
                'action_config' => ['location_request' => true],
                'sort' => 10,
            ],
            [
                'key' => 'normalize_pickup',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'pickup',
                    'prefix' => 'pickup',
                    'retry_step' => 'ask_pickup',
                ],
                'next_step_key' => 'ask_drop',
                'sort' => 11,
            ],
            [
                'key' => 'ask_drop',
                'type' => 'ask',
                'prompt' => 'Please share your drop location.',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'drop',
                    'error' => 'Please send a location pin or type a drop address.',
                ],
                'next_step_key' => 'normalize_drop',
                'action_config' => ['location_request' => true],
                'sort' => 12,
            ],
            [
                'key' => 'normalize_drop',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'drop',
                    'prefix' => 'drop',
                    'retry_step' => 'ask_drop',
                ],
                'next_step_key' => 'list_vehicles',
                'sort' => 13,
            ],
            [
                'key' => 'list_vehicles',
                'type' => 'action',
                'action_code' => 'list_vehicles',
                'next_step_key' => 'ask_vehicle',
                'sort' => 14,
            ],

            // ---- Rental path ----
            [
                'key' => 'ask_pickup_rental',
                'type' => 'ask',
                'prompt' => 'Please share your pickup location (send a location pin or type an address).',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'pickup',
                    'error' => 'Please send a location pin or type a pickup address.',
                ],
                'next_step_key' => 'normalize_pickup_rental',
                'action_config' => ['location_request' => true],
                'sort' => 20,
            ],
            [
                'key' => 'normalize_pickup_rental',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'pickup',
                    'prefix' => 'pickup',
                    'retry_step' => 'ask_pickup_rental',
                ],
                'next_step_key' => 'list_packages',
                'sort' => 21,
            ],
            [
                'key' => 'list_packages',
                'type' => 'action',
                'action_code' => 'list_rental_packages',
                'next_step_key' => 'select_package',
                'sort' => 22,
            ],
            [
                'key' => 'select_package',
                'type' => 'ask',
                'prompt' => 'Which package would you like?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'package_choice',
                    'error' => 'Please choose a package from the list.',
                ],
                'next_step_key' => 'apply_package',
                'sort' => 23,
            ],
            [
                'key' => 'apply_package',
                'type' => 'action',
                'action_code' => 'select_rental_package',
                'action_config' => ['retry_step' => 'list_packages'],
                'next_step_key' => 'ask_schedule',
                'sort' => 24,
            ],

            // ---- Shared: vehicle/package selection, schedule, confirm, create (all paths join here) ----
            [
                'key' => 'ask_vehicle',
                'type' => 'ask',
                'prompt' => 'Which vehicle would you like?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'vehicle_choice',
                    'error' => 'Please choose a vehicle from the list.',
                ],
                'next_step_key' => 'select_vehicle',
                'sort' => 50,
            ],
            [
                'key' => 'select_vehicle',
                'type' => 'action',
                'action_code' => 'select_vehicle',
                'action_config' => ['retry_step' => 'ask_vehicle'],
                'next_step_key' => 'ask_schedule',
                'sort' => 51,
            ],

            // ---- Schedule: Ride Now vs Schedule for Later (normal + rental join here) ----
            [
                'key' => 'ask_schedule',
                'type' => 'ask',
                'prompt' => 'When would you like this ride?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'schedule_choice',
                    'error' => 'Please choose Ride Now or Schedule for Later.',
                ],
                'next_step_key' => 'route_schedule',
                'action_config' => [
                    'buttons' => [
                        ['id' => 'now', 'title' => 'Ride Now'],
                        ['id' => 'later', 'title' => 'Schedule Later'],
                    ],
                ],
                'sort' => 55,
            ],
            [
                'key' => 'route_schedule',
                'type' => 'action',
                'action_code' => 'route_schedule',
                'sort' => 56,
            ],
            [
                'key' => 'ask_schedule_datetime',
                'type' => 'ask',
                'prompt' => 'What date/time would you like to be picked up? Please use format DD-MM-YYYY HH:mm, e.g. 25-12-2026 15:00.',
                'validation_rules' => [
                    'type' => 'text',
                    'variable' => 'schedule_datetime_raw',
                    'error' => 'Please type the pickup date/time as DD-MM-YYYY HH:mm.',
                ],
                'next_step_key' => 'normalize_schedule_datetime',
                'sort' => 57,
            ],
            [
                'key' => 'normalize_schedule_datetime',
                'type' => 'action',
                'action_code' => 'normalize_schedule_datetime',
                'action_config' => ['retry_step' => 'ask_schedule_datetime'],
                'next_step_key' => 'ask_confirm',
                'sort' => 58,
            ],

            [
                'key' => 'ask_confirm',
                'type' => 'ask',
                'prompt' => "{{confirm_summary}}\n\nConfirm booking?",
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'confirm_choice',
                    'error' => 'Please reply Yes or No.',
                ],
                'next_step_key' => 'create_ride',
                'action_config' => [
                    'buttons' => [
                        ['id' => 'yes', 'title' => 'Yes'],
                        ['id' => 'no', 'title' => 'No'],
                    ],
                ],
                'sort' => 59,
            ],
            [
                'key' => 'create_ride',
                'type' => 'action',
                'action_code' => 'create_taxi_ride',
                'action_config' => [
                    'require_yes' => true,
                    'retry_step' => 'ask_confirm',
                ],
                'next_step_key' => 'ride_booked',
                'sort' => 60,
            ],
            [
                'key' => 'ride_booked',
                'type' => 'message',
                'prompt' => 'You can reply status to track or cancel to cancel. Reply menu for the main menu.',
                'sort' => 61,
            ],
        ];

        $this->applySteps($flow, $steps);
    }

    protected function seedDeliveryFlow(): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => 'delivery', 'version' => 1],
            [
                'name' => 'Delivery Booking',
                'is_active' => true,
                'description' => 'Delivery booking: service menu (Delivery Now / Rental), goods type, schedule, confirm',
            ]
        );

        $steps = [
            [
                'key' => 'intro',
                'type' => 'message',
                'prompt' => "Let's book a delivery.",
                'next_step_key' => 'ask_service',
                'sort' => 1,
            ],
            [
                'key' => 'ask_service',
                'type' => 'action',
                'action_code' => 'list_delivery_services',
                'next_step_key' => 'select_service',
                'sort' => 2,
            ],
            [
                'key' => 'select_service',
                'type' => 'ask',
                'prompt' => 'Please choose a delivery service.',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'service_type',
                    'error' => 'Please choose a service from the list.',
                ],
                'next_step_key' => 'route_service',
                'sort' => 3,
            ],
            [
                'key' => 'route_service',
                'type' => 'action',
                'action_code' => 'route_service',
                'sort' => 4,
            ],

            // ---- Normal path ----
            [
                'key' => 'ask_pickup',
                'type' => 'ask',
                'prompt' => 'Please share the pickup location (send a location pin or type an address).',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'pickup',
                    'error' => 'Please send a location pin or type a pickup address.',
                ],
                'next_step_key' => 'normalize_pickup',
                'action_config' => ['location_request' => true],
                'sort' => 10,
            ],
            [
                'key' => 'normalize_pickup',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'pickup',
                    'prefix' => 'pickup',
                    'retry_step' => 'ask_pickup',
                ],
                'next_step_key' => 'ask_drop',
                'sort' => 11,
            ],
            [
                'key' => 'ask_drop',
                'type' => 'ask',
                'prompt' => 'Please share the drop location.',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'drop',
                    'error' => 'Please send a location pin or type a drop address.',
                ],
                'next_step_key' => 'normalize_drop',
                'action_config' => ['location_request' => true],
                'sort' => 12,
            ],
            [
                'key' => 'normalize_drop',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'drop',
                    'prefix' => 'drop',
                    'retry_step' => 'ask_drop',
                ],
                'next_step_key' => 'ask_goods_type',
                'sort' => 13,
            ],

            // ---- Rental path ----
            [
                'key' => 'ask_pickup_rental',
                'type' => 'ask',
                'prompt' => 'Please share the pickup location (send a location pin or type an address).',
                'validation_rules' => [
                    'type' => 'location_or_text',
                    'variable' => 'pickup',
                    'error' => 'Please send a location pin or type a pickup address.',
                ],
                'next_step_key' => 'normalize_pickup_rental',
                'action_config' => ['location_request' => true],
                'sort' => 20,
            ],
            [
                'key' => 'normalize_pickup_rental',
                'type' => 'action',
                'action_code' => 'normalize_location',
                'action_config' => [
                    'source' => 'pickup',
                    'prefix' => 'pickup',
                    'retry_step' => 'ask_pickup_rental',
                ],
                'next_step_key' => 'ask_goods_type',
                'sort' => 21,
            ],

            // ---- Goods type (shared by normal + rental) ----
            [
                'key' => 'ask_goods_type',
                'type' => 'action',
                'action_code' => 'list_goods_types',
                'action_config' => ['skip_to' => 'ask_goods_quantity'],
                'next_step_key' => 'select_goods_type',
                'sort' => 30,
            ],
            [
                'key' => 'select_goods_type',
                'type' => 'ask',
                'prompt' => 'What type of goods are you sending?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'goods_type_choice',
                    'error' => 'Please choose a goods type from the list.',
                ],
                'next_step_key' => 'apply_goods_type',
                'sort' => 31,
            ],
            [
                'key' => 'apply_goods_type',
                'type' => 'action',
                'action_code' => 'apply_goods_type',
                'action_config' => ['retry_step' => 'ask_goods_type'],
                'next_step_key' => 'ask_goods_quantity',
                'sort' => 32,
            ],
            [
                'key' => 'ask_goods_quantity',
                'type' => 'ask',
                'prompt' => 'How much are you sending? (e.g. 1 box, 5 kg, 2 items)',
                'validation_rules' => [
                    'type' => 'text',
                    'variable' => 'goods_type_quantity',
                    'error' => 'Please describe the quantity (e.g. 1 box, 5 kg).',
                ],
                'next_step_key' => 'route_to_options',
                'sort' => 33,
            ],
            [
                'key' => 'route_to_options',
                'type' => 'action',
                'action_code' => 'route_service',
                'action_config' => [
                    'routes' => [
                        'normal' => 'list_vehicles',
                        'rental' => 'list_packages',
                    ],
                ],
                'sort' => 34,
            ],

            // ---- Vehicle / package selection ----
            [
                'key' => 'list_vehicles',
                'type' => 'action',
                'action_code' => 'list_delivery_vehicles',
                'next_step_key' => 'ask_vehicle',
                'sort' => 40,
            ],
            [
                'key' => 'list_packages',
                'type' => 'action',
                'action_code' => 'list_delivery_rental_packages',
                'next_step_key' => 'select_package',
                'sort' => 41,
            ],
            [
                'key' => 'ask_vehicle',
                'type' => 'ask',
                'prompt' => 'Which vehicle would you like?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'vehicle_choice',
                    'error' => 'Please choose a vehicle from the list.',
                ],
                'next_step_key' => 'select_vehicle',
                'sort' => 50,
            ],
            [
                'key' => 'select_vehicle',
                'type' => 'action',
                'action_code' => 'select_vehicle',
                'action_config' => ['retry_step' => 'ask_vehicle'],
                'next_step_key' => 'ask_schedule',
                'sort' => 51,
            ],
            [
                'key' => 'select_package',
                'type' => 'ask',
                'prompt' => 'Which package would you like?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'package_choice',
                    'error' => 'Please choose a package from the list.',
                ],
                'next_step_key' => 'apply_package',
                'sort' => 52,
            ],
            [
                'key' => 'apply_package',
                'type' => 'action',
                'action_code' => 'select_rental_package',
                'action_config' => ['retry_step' => 'list_packages'],
                'next_step_key' => 'ask_schedule',
                'sort' => 53,
            ],

            // ---- Schedule + confirm ----
            [
                'key' => 'ask_schedule',
                'type' => 'ask',
                'prompt' => 'When would you like this delivery?',
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'schedule_choice',
                    'error' => 'Please choose Deliver Now or Schedule for Later.',
                ],
                'next_step_key' => 'route_schedule',
                'action_config' => [
                    'buttons' => [
                        ['id' => 'now', 'title' => 'Deliver Now'],
                        ['id' => 'later', 'title' => 'Schedule Later'],
                    ],
                ],
                'sort' => 55,
            ],
            [
                'key' => 'route_schedule',
                'type' => 'action',
                'action_code' => 'route_schedule',
                'sort' => 56,
            ],
            [
                'key' => 'ask_schedule_datetime',
                'type' => 'ask',
                'prompt' => 'What date/time would you like to be picked up? Please use format DD-MM-YYYY HH:mm, e.g. 25-12-2026 15:00.',
                'validation_rules' => [
                    'type' => 'text',
                    'variable' => 'schedule_datetime_raw',
                    'error' => 'Please type the pickup date/time as DD-MM-YYYY HH:mm.',
                ],
                'next_step_key' => 'normalize_schedule_datetime',
                'sort' => 57,
            ],
            [
                'key' => 'normalize_schedule_datetime',
                'type' => 'action',
                'action_code' => 'normalize_schedule_datetime',
                'action_config' => ['retry_step' => 'ask_schedule_datetime'],
                'next_step_key' => 'ask_confirm',
                'sort' => 58,
            ],
            [
                'key' => 'ask_confirm',
                'type' => 'ask',
                'prompt' => "{{confirm_summary}}\n\nConfirm booking?",
                'validation_rules' => [
                    'type' => 'button',
                    'variable' => 'confirm_choice',
                    'error' => 'Please reply Yes or No.',
                ],
                'next_step_key' => 'create_ride',
                'action_config' => [
                    'buttons' => [
                        ['id' => 'yes', 'title' => 'Yes'],
                        ['id' => 'no', 'title' => 'No'],
                    ],
                ],
                'sort' => 59,
            ],
            [
                'key' => 'create_ride',
                'type' => 'action',
                'action_code' => 'create_delivery_ride',
                'action_config' => [
                    'require_yes' => true,
                    'retry_step' => 'ask_confirm',
                ],
                'next_step_key' => 'ride_booked',
                'sort' => 60,
            ],
            [
                'key' => 'ride_booked',
                'type' => 'message',
                'prompt' => 'You can reply status to track or cancel to cancel. Reply menu for the main menu.',
                'sort' => 61,
            ],
        ];

        $this->applySteps($flow, $steps);

        // Retire the old parcel stub flow if it still exists from earlier installs.
        ConversationFlow::query()->where('code', 'parcel')->update(['is_active' => false]);
    }

    protected function seedStubFlow(string $code, string $name, string $description): void
    {
        $flow = ConversationFlow::query()->updateOrCreate(
            ['code' => $code, 'version' => 1],
            [
                'name' => $name,
                'is_active' => true,
                'description' => $description,
            ]
        );

        $steps = [
            [
                'key' => 'intro',
                'type' => 'message',
                'prompt' => "You selected {$name}. Let's collect a few details.",
                'next_step_key' => 'ask_pickup',
                'sort' => 1,
            ],
            [
                'key' => 'ask_pickup',
                'type' => 'ask',
                'prompt' => 'Please share your pickup location (send a location pin or type an address).',
                'validation_rules' => ['type' => 'location_or_text', 'variable' => 'pickup', 'error' => 'Please provide a pickup location.'],
                'next_step_key' => 'ask_drop',
                'action_config' => ['location_request' => true],
                'sort' => 2,
            ],
            [
                'key' => 'ask_drop',
                'type' => 'ask',
                'prompt' => 'Please share your drop location.',
                'validation_rules' => ['type' => 'location_or_text', 'variable' => 'drop', 'error' => 'Please provide a drop location.'],
                'next_step_key' => 'coming_soon',
                'action_config' => ['location_request' => true],
                'sort' => 3,
            ],
            [
                'key' => 'coming_soon',
                'type' => 'end',
                'prompt' => 'Thanks! Pickup: {{pickup}} → Drop: {{drop}}. Parcel booking is coming in Phase 3. Reply menu to start over.',
                'action_code' => 'end',
                'sort' => 4,
            ],
        ];

        $this->applySteps($flow, $steps);
    }
}
