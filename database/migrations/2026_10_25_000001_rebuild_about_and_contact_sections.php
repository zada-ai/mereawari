<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $page = $this->defaultPage();
        $clean = fn ($value) => trim(preg_replace('/\s+/', ' ', strip_tags((string) $value)));
        $now = now();

        $this->seed('about', [
            'title' => trim($clean($page->about_title_1 ?? '') . ' ' . $clean($page->about_title_2 ?? '')) ?: 'About Our Company',
            'subtitle' => $clean($page->about_para ?? '') ?: 'We help people get what they need, from rides to dinner to medicine, with local businesses and drivers they can trust.',
            'extra' => ['eyebrow' => 'About us', 'cta_label' => 'Get in touch'],
            'settings' => ['about_image' => $page->about_img ?? ''],
            'items' => [
                ['icon' => 'ri-rocket-2-line', 'title' => 'Our mission', 'text' => 'To make everyday errands, meals and rides simple, fast and reliable for everyone.'],
                ['icon' => 'ri-eye-line', 'title' => 'Our vision', 'text' => 'One app that connects people with the local businesses and drivers around them.'],
                ['icon' => 'ri-shield-star-line', 'title' => 'Our promise', 'text' => 'Clear prices, verified partners and support that really answers.'],
                ['icon' => 'ri-team-line', 'title' => 'Our people', 'text' => 'A passionate team and a growing network of stores and delivery partners.'],
            ],
        ]);

        $this->seed('contact', [
            'title' => $clean($page->contact_heading ?? '') ?: 'Get in touch',
            'subtitle' => $clean($page->contact_para ?? '') ?: 'Questions, feedback or a partnership idea? Send us a message and we will get back to you.',
            'extra' => array_filter([
                'address' => $clean($page->contact_address ?? ''),
                'address_label' => 'Office address',
                'phone_label' => 'Phone',
                'email_label' => 'Email',
                'website_label' => 'Website',
                'hours_label' => 'Opening hours',
                'form_title' => 'Send us a message',
                'name_placeholder' => $clean($page->form_name ?? '') ?: 'Your name',
                'email_placeholder' => $clean($page->form_mail ?? '') ?: 'Your email',
                'subject_placeholder' => $clean($page->form_subject ?? '') ?: 'Subject',
                'message_placeholder' => $clean($page->form_message ?? '') ?: 'How can we help?',
                'send_label' => $clean($page->form_btn ?? '') ?: 'Send message',
                'success_text' => 'Thank you! Your message has been sent.',
                'error_text' => 'Something went wrong. Please try again in a moment.',
                'required_text' => 'Please fill in every field with a valid email address.',
            ], fn ($value) => $value !== ''),
            'settings' => [
                'phone' => $clean($page->contact_phone ?? ''),
                'email' => $clean($page->contact_mail ?? ''),
                'website' => $clean($page->contact_web ?? ''),
            ],
        ]);

        // The CEO block is gone.
        DB::table('landing_sections')->where('key', 'ceo')->delete();

        // Keep the order contiguous after the removal.
        foreach (DB::table('landing_sections')->orderBy('sort_order')->orderBy('id')->pluck('id')->values() as $position => $id) {
            DB::table('landing_sections')->where('id', $id)->update(['sort_order' => $position, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // The removed CEO block cannot be restored from here; its old fields remain in single_landing_page.
    }

    private function defaultPage(): ?object
    {
        if (! Schema::hasTable('single_landing_page')) {
            return null;
        }

        return DB::table('single_landing_page')->where('locale', 'en')->first() ?? DB::table('single_landing_page')->orderBy('created_at')->first();
    }

    /** Fills a section only when it has no content yet, so editing is never overwritten. */
    private function seed(string $key, array $content): void
    {
        $now = now();
        $row = DB::table('landing_sections')->where('key', $key)->first();

        $sectionId = $row->id ?? DB::table('landing_sections')->insertGetId([
            'key' => $key,
            'is_active' => true,
            'sort_order' => 9999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (DB::table('landing_section_translations')->where('landing_section_id', $sectionId)->exists()) {
            return;
        }

        DB::table('landing_sections')->where('id', $sectionId)->update(['settings' => json_encode($content['settings'] ?? [])]);

        DB::table('landing_section_translations')->insert([
            'landing_section_id' => $sectionId,
            'locale' => 'en',
            'title' => $content['title'],
            'subtitle' => $content['subtitle'],
            'extra' => json_encode($content['extra'] ?? []),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach ($content['items'] ?? [] as $position => $item) {
            $itemId = DB::table('landing_items')->insertGetId([
                'landing_section_id' => $sectionId,
                'sort_order' => $position,
                'is_active' => true,
                'icon' => $item['icon'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('landing_item_translations')->insert([
                'landing_item_id' => $itemId,
                'locale' => 'en',
                'title' => $item['title'],
                'text' => $item['text'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
