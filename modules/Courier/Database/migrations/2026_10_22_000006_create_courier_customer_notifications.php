<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Courier\Support\CourierNotificationCopy;

return new class extends Migration
{
    public function up(): void
    {
        // What has already been pushed to the customer, so no event is ever sent twice for the same job.
        Schema::create('courier_customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id');
            $table->string('event', 80);
            $table->timestamp('created_at')->nullable();

            $table->foreign('courier_order_id', 'courier_cust_notif_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->unique(['courier_order_id', 'event'], 'courier_cust_notif_unique');
        });

        // Make each notification editable on the notification channels page (wording per language, or switched off).
        // Rows that already exist are left alone.
        if (! Schema::hasTable('notification_channels') || ! Schema::hasTable('notification_channels_translations')) {
            return;
        }

        foreach (CourierNotificationCopy::TOPICS as $event => $topic) {
            if (DB::table('notification_channels')->where('topics', $topic)->exists()) {
                continue;
            }

            $copy = CourierNotificationCopy::defaults()[$event];
            $id = (string) Str::uuid();
            DB::table('notification_channels')->insert([
                'id' => $id,
                'role' => 'user',
                'topics' => $topic,
                'topics_content' => 'Choose how the customer is notified: '.strtolower($topic),
                'push_notification' => 1,
                'mail' => 0,
                'sms' => 0,
                'email_subject' => $copy['en'][0],
                'mail_body' => '',
                'show_button' => 0,
                'show_img' => 0,
                'show_fbicon' => 0,
                'show_instaicon' => 0,
                'show_twittericon' => 0,
                'show_linkedinicon' => 0,
                'push_title' => $copy['en'][0],
                'push_body' => $copy['en'][1],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ($copy as $locale => [$title, $body]) {
                DB::table('notification_channels_translations')->insert([
                    'notification_channel_id' => $id,
                    'locale' => $locale,
                    'email_subject' => $title,
                    'mail_body' => '',
                    'push_title' => $title,
                    'push_body' => $body,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_customer_notifications');

        if (Schema::hasTable('notification_channels')) {
            $ids = DB::table('notification_channels')->whereIn('topics', array_values(CourierNotificationCopy::TOPICS))->pluck('id');
            if (Schema::hasTable('notification_channels_translations')) {
                DB::table('notification_channels_translations')->whereIn('notification_channel_id', $ids)->delete();
            }
            DB::table('notification_channels')->whereIn('id', $ids)->delete();
        }
    }
};
