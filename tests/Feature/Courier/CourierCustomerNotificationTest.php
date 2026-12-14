<?php

namespace Tests\Feature\Courier;

use App\Jobs\Notifications\SendPushNotification;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierRatingService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierTipService;

class CourierCustomerNotificationTest extends CourierTestCase
{
    use MakesReturnJobs;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([SendPushNotification::class]);
        $this->seedPricing();
        $this->setting('food_cod_outstanding_limit', '1000');
        Schema::table('users', function ($t) {
            $t->string('lang')->nullable();
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    /** A customer who can receive pushes. */
    private function customer(float $wallet = 0, string $lang = 'en'): \App\Models\User
    {
        $user = $this->makeCustomer($wallet, 'Cara Lee');
        \DB::table('users')->where('id', $user->id)->update(['fcm_token' => 'tok-'.$user->id, 'lang' => $lang]);

        return $user->fresh();
    }

    /** @return list<array{title: string, body: string, data: array<string, mixed>}> */
    private function pushes(): array
    {
        return Bus::dispatched(SendPushNotification::class)->map(function ($job) {
            $read = fn (string $p) => (function () use ($p) { return $this->{$p}; })->call($job);

            return ['title' => $read('title'), 'body' => $read('body'), 'data' => $read('data'), 'user' => $read('user')];
        })->all();
    }

    private function events(): array
    {
        return array_map(fn ($p) => $p['data']['event'], $this->pushes());
    }

    private function place($user, string $method = 'cash', array $extra = []): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => $method] + $extra);
    }

    // ---- the journey ------------------------------------------------------------------------

    public function test_the_customer_hears_about_each_step_of_a_delivery_once(): void
    {
        $user = $this->customer();
        $driver = $this->makeDriver(['name' => 'Asha Rao']);
        $order = $this->place($user);

        $this->attempt($order, $driver, [null]);

        $this->assertSame(['placed', 'driver_assigned', 'picked_up', 'delivered'], $this->events());
        $pushes = $this->pushes();
        $this->assertSame('Parcel booked', $pushes[0]['title']);
        $this->assertStringContainsString('#'.$order->order_no, $pushes[0]['body']);
        $this->assertStringContainsString('Asha', $pushes[1]['body']);
        $this->assertStringNotContainsString('Rao', $pushes[1]['body'], 'a first name only');
        $this->assertSame('courier_order', $pushes[3]['data']['push_type']);
        $this->assertSame($order->id, $pushes[3]['data']['courier_order_id']);
        $this->assertSame($user->id, $pushes[3]['user']->id);
    }

    public function test_a_repeat_never_sends_the_same_event_twice(): void
    {
        $user = $this->customer();
        $order = $this->place($user);
        $notices = app(\Modules\Courier\Services\CourierCustomerNotificationService::class);

        $notices->notify($order, 'placed');
        $notices->notify($order, 'placed');
        $notices->notify($order->fresh(), 'placed');

        $this->assertSame(['placed'], $this->events(), 'the first from create(), none from the repeats');
        $this->assertSame(1, \DB::table('courier_customer_notifications')->where('courier_order_id', $order->id)->where('event', 'placed')->count());
    }

    public function test_each_drop_off_of_a_multi_drop_job_is_announced_on_its_own(): void
    {
        $user = $this->customer(1000);
        $order = $this->twoDrops(['order' => ['user_id' => $user->id, 'payment_method' => 'cash']]);

        $this->attempt($order, $this->makeDriver(), [null, null]);

        $this->assertSame(['placed', 'driver_assigned', 'picked_up', 'delivered', 'delivered'], $this->events());
    }

    // ---- when something goes wrong ----------------------------------------------------------

    public function test_a_failed_drop_off_that_cannot_come_back_says_it_failed(): void
    {
        $user = $this->customer();
        $order = $this->place($user);

        $this->attempt($order, $this->makeDriver(), ['other']); // "other" is left to a human: no return

        $this->assertSame(['placed', 'driver_assigned', 'picked_up', 'delivery_failed'], $this->events());
    }

    public function test_a_failed_drop_off_that_comes_back_sends_one_message_not_two(): void
    {
        $this->setting('courier_return_enabled', '1');
        $user = $this->customer(1000);
        $order = $this->place($user, 'wallet');

        $this->attempt($order, $this->makeDriver(['name' => 'Asha Rao']), ['recipient_unavailable']);

        $events = $this->events();
        $this->assertContains('return_started', $events);
        $this->assertNotContains('delivery_failed', $events, 'the "coming back" message covers it');
        $started = collect($this->pushes())->firstWhere('data.event', 'return_started');
        $this->assertStringContainsString('#'.$order->order_no, $started['body'], 'under the job number the customer knows');
        $this->assertStringContainsString('Asha', $started['body']);
        $this->assertMatchesRegularExpression('/\d+\.\d{2}/', $started['body'], 'the fee is named');
    }

    public function test_a_failed_pickup_says_so(): void
    {
        $user = $this->customer();
        $driver = $this->makeDriver();
        $order = $this->place($user);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);

        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        $this->assertSame(['placed', 'driver_assigned', 'pickup_failed'], $this->events());
    }

    public function test_the_return_trip_is_reported_under_the_original_job(): void
    {
        $this->setting('courier_return_enabled', '1');
        $user = $this->customer();
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->place($user), $driver);
        $job = $this->returnJob($parent);
        $home = $job->load('stops')->stops->firstWhere('type', 'dropoff');

        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => $home->otp]]);

        $events = $this->events();
        $this->assertSame(1, count(array_keys($events, 'returned')));
        $this->assertNotContains('delivered', $events, 'handing it back is not a delivery');
        $returned = collect($this->pushes())->firstWhere('data.event', 'returned');
        $this->assertSame($parent->id, $returned['data']['courier_order_id']);
        $this->assertStringContainsString('#'.$parent->order_no, $returned['body']);
    }

    public function test_a_return_that_fails_is_reported(): void
    {
        $this->setting('courier_return_enabled', '1');
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->place($this->customer()), $driver);
        $home = $this->returnJob($parent)->load('stops')->stops->firstWhere('type', 'dropoff');

        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->fail($driver, $home->id, 'other');

        $this->assertContains('return_failed', $this->events());
        $this->assertSame($parent->id, collect($this->pushes())->firstWhere('data.event', 'return_failed')['data']['courier_order_id']);
    }

    public function test_a_cancellation_by_someone_else_is_announced_but_the_customers_own_is_not(): void
    {
        $user = $this->customer();
        $mine = $this->place($user);
        $theirs = $this->place($user);

        app(CourierOrderService::class)->cancel($mine, null, 'customer');
        $this->assertNotContains('cancelled', $this->events());

        app(CourierOrderService::class)->cancel($theirs, null, 'dispatcher');
        $this->assertContains('cancelled', $this->events());
    }

    public function test_nobody_taking_the_job_says_so(): void
    {
        $order = $this->place($this->customer(1000), 'wallet');
        CourierOrder::whereKey($order->id)->update(['status' => 'pooled', 'pool_expires_at' => now()->subMinute()]);

        app(CourierPoolService::class)->expireStale();

        $this->assertContains('no_driver', $this->events());
    }

    public function test_thanks_for_a_rating_and_a_tip_but_not_for_skipping(): void
    {
        $user = $this->customer(500);
        $driver = $this->makeDriver(['name' => 'Asha Rao']);
        $order = $this->attempt($this->place($user), $driver, [null]);

        app(CourierRatingService::class)->rate($order->fresh(), $user, 5, 'Great', ['polite']);
        app(CourierTipService::class)->payAfterDelivery($order->fresh(), $user, 20);

        $events = $this->events();
        $this->assertContains('rating_thanks', $events);
        $this->assertContains('tip_thanks', $events);
        $tip = collect($this->pushes())->firstWhere('data.event', 'tip_thanks');
        $this->assertStringContainsString('Asha', $tip['body']);

        $other = $this->attempt($this->place($user), $driver, [null]);
        $before = count($this->pushes());
        app(CourierRatingService::class)->skip($other->fresh(), $user);
        $this->assertSame($before, count($this->pushes()), 'skipping is not feedback');
    }

    // ---- who and what -----------------------------------------------------------------------

    public function test_no_push_for_marketplace_jobs_walk_in_bookings_or_a_phone_without_a_token(): void
    {
        $driver = $this->makeDriver();
        $this->attempt($this->place($this->customer(), 'platform_funded', ['source_type' => 'ecommerce', 'source_id' => 's1']), $driver, [null]);
        $this->attempt(app(CourierOrderService::class)->create($this->jobPayload() + ['payment_method' => 'cash']), $driver, [null]); // no account
        $noToken = $this->makeCustomer();
        $this->attempt($this->place($noToken), $driver, [null]);

        $this->assertSame([], $this->pushes());
    }

    public function test_the_wording_follows_the_customers_language_with_english_as_the_fallback(): void
    {
        $es = $this->customer(0, 'es');
        $this->place($es);
        $de = $this->customer(0, 'de');
        $this->place($de);

        [$spanish, $german] = $this->pushes();

        $this->assertSame('Paquete reservado', $spanish['title']);
        $this->assertSame('Parcel booked', $german['title'], 'no German wording: English');
    }

    public function test_one_setting_switches_every_notification_off(): void
    {
        $this->setting('courier_customer_notifications_enabled', '0');

        $this->attempt($this->place($this->customer()), $this->makeDriver(), [null]);

        $this->assertSame([], $this->pushes());
    }

    // ---- admin-edited wording ---------------------------------------------------------------

    private function channelTables(): void
    {
        Schema::create('notification_channels', function ($t) {
            $t->char('id', 36)->primary();
            $t->string('topics')->nullable();
            $t->tinyInteger('push_notification')->default(1);
            $t->text('push_title')->nullable();
            $t->text('push_body')->nullable();
        });
        Schema::create('notification_channels_translations', function ($t) {
            $t->increments('id');
            $t->char('notification_channel_id', 36);
            $t->string('locale');
            $t->text('push_title')->nullable();
            $t->text('push_body')->nullable();
        });
    }

    public function test_an_admin_can_reword_or_switch_off_a_notification(): void
    {
        $this->channelTables();
        $id = (string) \Str::uuid();
        \DB::table('notification_channels')->insert(['id' => $id, 'topics' => 'Courier Customer Order Placed', 'push_notification' => 1, 'push_title' => 'Booked!', 'push_body' => 'Hi {name}, #{order_no} is booked.']);
        $off = (string) \Str::uuid();
        \DB::table('notification_channels')->insert(['id' => $off, 'topics' => 'Courier Customer Driver Assigned', 'push_notification' => 0, 'push_title' => 'x', 'push_body' => 'x']);
        \DB::table('notification_channels_translations')->insert(['notification_channel_id' => $id, 'locale' => 'es', 'push_title' => '¡Reservado!', 'push_body' => 'Hola {name}, #{order_no} reservado.']);

        $en = $this->customer(0, 'en');
        $es = $this->customer(0, 'es');
        $order = $this->place($en);
        $this->place($es);
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);

        $pushes = $this->pushes();
        $this->assertSame('Booked!', $pushes[0]['title'], 'the admin\'s wording');
        $this->assertSame("Hi Cara Lee, #{$order->order_no} is booked.", $pushes[0]['body']);
        $this->assertSame('¡Reservado!', $pushes[1]['title'], 'in the customer\'s language');
        $this->assertCount(2, $pushes, 'the driver-assigned push is switched off on the channels page');
    }

    public function test_a_blank_admin_field_falls_back_to_the_built_in_wording(): void
    {
        $this->channelTables();
        \DB::table('notification_channels')->insert(['id' => (string) \Str::uuid(), 'topics' => 'Courier Customer Order Placed', 'push_notification' => 1, 'push_title' => '  ', 'push_body' => '']);

        $this->place($this->customer());

        $this->assertSame('Parcel booked', $this->pushes()[0]['title']);
    }

    public function test_every_event_has_wording_in_all_four_languages_and_a_topic(): void
    {
        $copy = \Modules\Courier\Support\CourierNotificationCopy::defaults();

        $this->assertEqualsCanonicalizing(array_keys(\Modules\Courier\Support\CourierNotificationCopy::TOPICS), array_keys($copy));
        foreach ($copy as $event => $byLocale) {
            $this->assertEqualsCanonicalizing(['en', 'es', 'ar', 'fr'], array_keys($byLocale), $event);
            foreach ($byLocale as $locale => [$title, $body]) {
                $this->assertNotSame('', trim($title.$body), "$event/$locale");
                $this->assertStringContainsString('{order_no}', $body, "$event/$locale names the order");
            }
        }
        $this->assertCount(count($copy), array_unique(\Modules\Courier\Support\CourierNotificationCopy::TOPICS));
    }
}
