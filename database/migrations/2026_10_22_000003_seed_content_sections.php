<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $ids = [];

        // A row for every section of the config (fresh installs already have them).
        foreach (array_keys(config('landing_sections', [])) as $key) {
            $row = DB::table('landing_sections')->where('key', $key)->first();

            $ids[$key] = $row->id ?? DB::table('landing_sections')->insertGetId([
                'key' => $key,
                'is_active' => true,
                'sort_order' => 9999,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->placeNewSections();

        foreach ($this->content() as $key => $content) {
            if (! isset($ids[$key]) || DB::table('landing_section_translations')->where('landing_section_id', $ids[$key])->exists()) {
                continue;
            }

            DB::table('landing_sections')->where('id', $ids[$key])->update(['settings' => $content['settings'] ?? null]);

            DB::table('landing_section_translations')->insert([
                'landing_section_id' => $ids[$key],
                'locale' => 'en',
                'title' => $content['title'],
                'subtitle' => $content['subtitle'] ?? null,
                'extra' => isset($content['extra']) ? json_encode($content['extra']) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($content['items'] ?? [] as $position => $item) {
                $itemId = DB::table('landing_items')->insertGetId([
                    'landing_section_id' => $ids[$key],
                    'sort_order' => $position,
                    'is_active' => true,
                    'icon' => $item['icon'] ?? null,
                    'value' => $item['value'] ?? null,
                    'link' => $item['link'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('landing_item_translations')->insert([
                    'landing_item_id' => $itemId,
                    'locale' => 'en',
                    'title' => $item['title'],
                    'text' => $item['text'] ?? null,
                    'extra' => isset($item['extra']) ? json_encode($item['extra']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // The new Features section replaces the older Advantages block (still there, switched off).
        DB::table('landing_sections')->where('key', 'advantages')->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('landing_sections')->whereIn('key', ['features', 'zones', 'referral', 'earn', 'testimonials', 'faq'])->delete();
        DB::table('landing_sections')->where('key', 'advantages')->update(['is_active' => true]);
    }

    /**
     * Put sections that are new to the order (sort_order 9999) right after the config
     * neighbour that comes before them, without disturbing an order an admin has set.
     */
    private function placeNewSections(): void
    {
        $configOrder = array_keys(config('landing_sections', []));
        $current = DB::table('landing_sections')->where('sort_order', '<', 9999)->orderBy('sort_order')->orderBy('id')->pluck('key')->all();
        $new = DB::table('landing_sections')->where('sort_order', '>=', 9999)->pluck('key')->all();

        foreach ($configOrder as $index => $key) {
            if (! in_array($key, $new, true)) {
                continue;
            }

            $after = null;

            for ($i = $index - 1; $i >= 0; $i--) {
                if (in_array($configOrder[$i], $current, true)) {
                    $after = $configOrder[$i];
                    break;
                }
            }

            $position = $after === null ? 0 : array_search($after, $current, true) + 1;
            array_splice($current, $position, 0, [$key]);
        }

        foreach ($current as $position => $key) {
            DB::table('landing_sections')->where('key', $key)->update(['sort_order' => $position]);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function content(): array
    {
        $page = Schema::hasTable('single_landing_page') ? DB::table('single_landing_page')->orderBy('created_at')->first() : null;

        return [
            'features' => [
                'title' => 'Why people trust us',
                'subtitle' => 'Everything you need for a smooth experience, from the first tap to your door.',
                'items' => [
                    ['icon' => 'ri-shield-check-line', 'title' => 'Trusted by customers and stores', 'text' => 'Verified stores and partners, with support whenever you need it.'],
                    ['icon' => 'ri-shopping-bag-3-line', 'title' => 'A great shopping experience', 'text' => 'Browse, compare and order from stores near you in a few taps.'],
                    ['icon' => 'ri-secure-payment-line', 'title' => 'Secure payments', 'text' => 'Pay online or on delivery with protected payment gateways.'],
                    ['icon' => 'ri-truck-line', 'title' => 'Flexible delivery', 'text' => 'Pick the time that suits you, with delivery or pickup.'],
                    ['icon' => 'ri-map-pin-2-line', 'title' => 'Live tracking', 'text' => 'Follow your ride or order on the map, all the way to your door.'],
                ],
            ],

            'zones' => [
                'title' => 'Where we deliver',
                'subtitle' => 'Check whether we cover your area.',
                'settings' => ['min_zones' => '2', 'zone_ids' => []],
                'extra' => [
                    'check_label' => 'Check my area',
                    'covered_text' => 'Great news, we deliver to your location!',
                    'not_covered_text' => 'We do not deliver here yet, but we are growing.',
                    'locate_error_text' => 'We could not read your location. Please allow location access and try again.',
                ],
            ],

            'referral' => [
                'title' => 'Refer friends and earn rewards',
                'subtitle' => 'Invite friends to join. You both get a reward when they get started.',
                'settings' => ['cta_url' => ''],
                'extra' => ['cta_label' => 'Invite friends'],
            ],

            'earn' => [
                'title' => 'Earn with us',
                'subtitle' => 'Grow your business or earn on your own schedule.',
                'settings' => [
                    'vendor_android' => '',
                    'vendor_ios' => '',
                    'rider_android' => $page->download_driver_link_android ?? '',
                    'rider_ios' => $page->download_driver_link_apple ?? '',
                ],
                'extra' => ['apply_label' => 'Apply on the web'],
                'items' => [
                    ['icon' => 'ri-store-2-line', 'title' => 'Become a seller', 'text' => 'Reach thousands of customers and manage your orders effortlessly.', 'link' => ''],
                    ['icon' => 'ri-e-bike-2-line', 'title' => 'Become a delivery partner', 'text' => 'Deliver on your own schedule and earn competitive pay with easy-to-use tools.', 'link' => ''],
                ],
            ],

            'testimonials' => [
                'title' => 'People who shared the love',
                'subtitle' => 'Sample feedback from customers, sellers and delivery partners.',
                'items' => [
                    ['value' => '5', 'title' => 'Aisha Rahman', 'text' => 'Ordering dinner and booking a ride from the same app is so convenient. Delivery is quick and I can track everything.', 'extra' => ['role' => 'Customer']],
                    ['value' => '5', 'title' => 'Marcus Lee', 'text' => 'Since joining as a seller our orders have doubled. The store app makes managing orders simple.', 'extra' => ['role' => 'Store owner']],
                    ['value' => '5', 'title' => 'Priya Nair', 'text' => 'I choose my own hours and the payouts are on time. A great way to earn alongside my studies.', 'extra' => ['role' => 'Delivery partner']],
                ],
            ],

            'faq' => [
                'title' => 'Frequently asked questions',
                'subtitle' => 'Quick answers to the things people ask most.',
                'items' => [
                    ['title' => 'How do I place an order?', 'text' => 'Choose a service, pick a store or enter your trip, add what you need and check out. You can follow your order live.'],
                    ['title' => 'Which payment methods can I use?', 'text' => 'You can pay online with the available payment gateways, or choose cash on delivery where it is offered.'],
                    ['title' => 'How fast is delivery?', 'text' => 'Most orders arrive within the time shown at checkout. It depends on the store and your distance.'],
                    ['title' => 'Can I track my order?', 'text' => 'Yes. Once a delivery partner accepts your order you can follow them on the map until they reach you.'],
                    ['title' => 'How do I become a seller or delivery partner?', 'text' => 'Use the "Earn with us" section above to apply. Our team will contact you to get you started.'],
                    ['title' => 'What if something goes wrong with my order?', 'text' => 'Contact support from the app or the contact form below and we will make it right.'],
                ],
            ],
        ];
    }
};
