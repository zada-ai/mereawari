<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landing_applications', function (Blueprint $table) {
            $table->id();
            // vendor (seller) or rider (delivery partner)
            $table->string('type', 20)->index();
            $table->string('name');
            $table->string('phone', 50);
            $table->string('email')->nullable();
            $table->string('city')->nullable();
            // Store name for sellers, vehicle for delivery partners.
            $table->string('business')->nullable();
            // Module key (food, grocery, ...) for sellers.
            $table->string('module', 50)->nullable();
            $table->text('message')->nullable();
            // new, contacted, approved, rejected
            $table->string('status', 20)->default('new')->index();
            $table->text('notes')->nullable();
            $table->string('locale', 20)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('landing_newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('locale', 20)->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        $this->seedPolicyPages();
        $this->seedSections();
        $this->defaultJoinLinks();
    }

    public function down(): void
    {
        DB::table('landing_sections')->whereIn('key', ['newsletter', 'apply_form', 'apply_vendor', 'apply_rider'])->delete();
        DB::table('landing_pages')->whereIn('slug', ['refund-policy', 'shipping-policy', 'cancellation-policy'])->delete();

        Schema::dropIfExists('landing_newsletter_subscribers');
        Schema::dropIfExists('landing_applications');
    }

    /** Pages for the footer. They stay out of the footer until an admin writes their content. */
    private function seedPolicyPages(): void
    {
        $now = now();
        $pages = ['refund-policy' => 'Refund Policy', 'shipping-policy' => 'Shipping Policy', 'cancellation-policy' => 'Cancellation Policy'];

        foreach ($pages as $slug => $title) {
            if (DB::table('landing_pages')->where('slug', $slug)->exists()) {
                continue;
            }

            $pageId = DB::table('landing_pages')->insertGetId(['slug' => $slug, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

            DB::table('landing_page_translations')->insert([
                'landing_page_id' => $pageId,
                'locale' => 'en',
                'title' => $title,
                'body' => '',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function seedSections(): void
    {
        $now = now();
        $ids = [];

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

            DB::table('landing_section_translations')->insert([
                'landing_section_id' => $ids[$key],
                'locale' => 'en',
                'title' => $content['title'] ?? null,
                'subtitle' => $content['subtitle'] ?? null,
                'extra' => json_encode($content['extra']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** Sellers and delivery partners can now apply on the website, so point the buttons there. */
    private function defaultJoinLinks(): void
    {
        $hero = DB::table('landing_sections')->where('key', 'hero')->first();

        if ($hero) {
            $settings = json_decode($hero->settings ?? '{}', true) ?: [];
            $settings['vendor_url'] = $settings['vendor_url'] ?? '';
            $settings['rider_url'] = $settings['rider_url'] ?? '';

            if ($settings['vendor_url'] === '') {
                $settings['vendor_url'] = '/apply/vendor';
            }

            if ($settings['rider_url'] === '') {
                $settings['rider_url'] = '/apply/rider';
            }

            DB::table('landing_sections')->where('id', $hero->id)->update(['settings' => json_encode($settings)]);
        }

        $earn = DB::table('landing_sections')->where('key', 'earn')->first();

        if ($earn) {
            $items = DB::table('landing_items')->where('landing_section_id', $earn->id)->orderBy('sort_order')->orderBy('id')->get();

            foreach ($items as $index => $item) {
                if (blank($item->link)) {
                    DB::table('landing_items')->where('id', $item->id)->update(['link' => $index === 0 ? '/apply/vendor' : '/apply/rider']);
                }
            }
        }
    }

    /** Place the new page section right after its config neighbour, keeping any admin-chosen order. */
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

            array_splice($current, $after === null ? 0 : array_search($after, $current, true) + 1, 0, [$key]);
        }

        foreach ($current as $position => $key) {
            DB::table('landing_sections')->where('key', $key)->update(['sort_order' => $position]);
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function content(): array
    {
        return [
            'newsletter' => [
                'title' => 'Sign up to our newsletter',
                'subtitle' => 'Get the latest news, offers and updates in your inbox.',
                'extra' => [
                    'placeholder' => 'Your email address',
                    'button_label' => 'Subscribe',
                    'success_text' => 'Thanks for subscribing!',
                    'invalid_text' => 'Please enter a valid email address.',
                ],
            ],
            'apply_form' => [
                'extra' => [
                    'name_label' => 'Full name',
                    'phone_label' => 'Phone number',
                    'email_label' => 'Email address',
                    'city_label' => 'City or area',
                    'module_label' => 'What will you sell?',
                    'message_label' => 'Anything else we should know?',
                    'submit_label' => 'Send application',
                    'success_title' => 'Thank you!',
                    'success_text' => 'We have received your application and our team will contact you soon.',
                    'error_text' => 'Something went wrong. Please check the form and try again.',
                    'back_label' => 'Back to home',
                ],
            ],
            'apply_vendor' => [
                'title' => 'Become a seller',
                'subtitle' => 'Tell us about your business and we will help you get started.',
                'extra' => ['business_label' => 'Store name'],
            ],
            'apply_rider' => [
                'title' => 'Become a delivery partner',
                'subtitle' => 'Deliver on your own schedule. Tell us a little about yourself and we will be in touch.',
                'extra' => ['business_label' => 'Vehicle (bike, car, van...)'],
            ],
        ];
    }
};
