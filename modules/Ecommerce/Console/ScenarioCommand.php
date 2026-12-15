<?php

namespace Modules\Ecommerce\Console;

use App\Models\Admin\Driver;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceHealthService;
use Modules\Ecommerce\Services\EcommercePayoutService;
use Modules\Ecommerce\Services\EcommerceProductService;
use Modules\Ecommerce\Services\EcommerceReportService;

/**
 * @group Ecommerce-Command-Scenario
 *
 * Runs a whole marketplace life on a SCRATCH database and checks the money at every step: a customer buys (cash and
 * wallet), the seller confirms and packs through the seller API, a driver collects and delivers with both codes, the
 * customer returns an item, the seller accepts the parcel, a payout is built and paid, and the health check and reports
 * must agree with all of it. Customer and seller calls go through the same HTTP kernel and tokens the apps use; the
 * driver's taps use the Courier services (the driver app's API needs a device).
 *
 * It WRITES test data. It refuses to run unless the database name contains "scratch", "scenario" or "probe".
 */
class ScenarioCommand extends Command
{
    protected $signature = 'ecommerce:scenario';

    protected $description = 'Run an end-to-end marketplace scenario on a scratch database and check every money step';

    private int $failures = 0;

    private int $checks = 0;

    public function handle(): int
    {
        $db = (string) DB::connection()->getDatabaseName();
        if (! preg_match('/scratch|scenario|probe/i', $db)) {
            $this->error("Refusing to run on '{$db}': this command writes test data. Use a throwaway database whose name contains scratch, scenario or probe.");

            return 2;
        }
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->error('Run it on MySQL: the zone lookup and the money columns are what is being proved.');

            return 2;
        }

        $this->info("Scenario on {$db}");
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $this->wipe();
        $w = $this->seed();
        $this->flow($w);
        $this->line('');
        $this->line("{$this->checks} checks, {$this->failures} failed.");

        return $this->failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    // ------------------------------------------------------------------ the world

    /** Start from an empty marketplace: the scratch database holds nothing worth keeping. */
    private function wipe(): void
    {
        $tables = collect(DB::select('SHOW TABLES'))->map(fn ($r) => array_values((array) $r)[0])
            ->filter(fn ($t) => preg_match('/^(ecommerce_|courier_|driver_|user_wallet|personal_access_tokens|food_store_payout_)/', $t) || in_array($t, ['users', 'drivers', 'zones', 'service_locations', 'payments']));
        foreach ($tables as $t) {
            DB::table($t)->truncate();
        }
    }

    /** @return array<string, mixed> */
    private function seed(): array
    {
        $now = now();
        $loc = (string) Str::uuid();
        $zone = (string) Str::uuid();
        DB::table('service_locations')->insert(['id' => $loc, 'country' => 1, 'name' => 'Scenario city', 'timezone' => 'Asia/Kolkata', 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::statement("INSERT INTO zones (id, name, service_location_id, unit, coordinates, active, created_at, updated_at) VALUES (?, 'Scenario zone', ?, '1', ST_GeomFromText('MULTIPOLYGON(((77.2 12.5, 78 12.5, 78 13.5, 77.2 13.5, 77.2 12.5)))'), 1, NOW(), NOW())", [$zone, $loc]);

        foreach (['ecommerce-addon' => '1', 'courier-delivery-addon' => '1', 'courier_show_on_driver_app' => '1', 'courier_pool_radius_km' => '5', 'courier_pool_max_radius_km' => '20', 'courier_distance_factor' => '1',
            'service_tax_for_ecommerce' => '10', 'ecommerce_payout_hold_days' => '0', 'ecommerce_minimum_payout_amount' => '1', 'ecommerce_cod_limits_enabled' => '0'] as $k => $v) {
            \App\Models\Setting::query()->updateOrCreate(['name' => $k], ['value' => $v]);
        }
        CourierSizeTier::query()->firstOrCreate(['code' => 'S'], ['name' => 'Small', 'max_weight_kg' => 5, 'fare_amount' => 0, 'sort_order' => 1, 'active' => true]);
        if (! CourierPricingRule::query()->exists()) {
            CourierPricingRule::query()->create(['service_level' => 'standard', 'base_fare' => 50, 'base_distance_km' => 2, 'per_km_fare' => 10, 'per_extra_stop_fare' => 15, 'min_fare' => 60, 'platform_commission_percent' => 20, 'active' => true]);
        }

        $customer = $this->user('Scenario Customer', '9000000001');
        $owner = $this->user('Scenario Seller', '9000000002');
        $driverUser = $this->user('Scenario Driver', '9000000003');
        $admin = $this->user('Scenario Admin', '9000000004');
        DB::table('user_wallet')->insert(['id' => (string) Str::uuid(), 'user_id' => $customer->id, 'amount_balance' => 5000, 'amount_added' => 5000, 'amount_spent' => 0, 'created_at' => $now, 'updated_at' => $now]);

        EcommerceStoreOwner::query()->create(['user_id' => $owner->id, 'approve' => true, 'active' => true, 'status' => 'approved']);
        $store = EcommerceStore::query()->create([
            'user_id' => $owner->id, 'name' => 'Scenario Store', 'address' => '1 Market Street', 'city' => 'Bengaluru', 'zone_id' => $zone, 'latitude' => 12.90, 'longitude' => 77.60,
            'handling_fee' => 5, 'approve' => true, 'active' => true, 'is_open' => true, 'status' => 'approved',
        ]);
        $category = \Modules\Ecommerce\Models\EcommerceCategory::query()->create(['name' => 'Scenario fashion', 'commission_percent' => 10]);
        $products = app(EcommerceProductService::class);
        $product = $products->save($store, $products->validate([
            'category_id' => $category->id, 'name' => 'Scenario Tee', 'status' => 'active',
            'options' => [['name' => 'Size', 'values' => ['M']]],
            'variants' => [['sku' => 'SCN-TEE-M', 'price' => 100, 'stock_qty' => 20, 'options' => ['M']]],
        ], $store));

        $methodId = DB::table('food_store_payout_methods')->insertGetId(['method_name' => 'bank', 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $fieldId = DB::table('food_store_payout_method_fields')->insertGetId(['food_store_payout_method_id' => $methodId, 'input_field_name' => 'account_number', 'is_required' => 1, 'input_field_type' => 'text', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('ecommerce_store_payout_infos')->insert(['id' => (string) Str::uuid(), 'ecommerce_store_id' => $store->id, 'food_store_payout_method_id' => $methodId, 'food_store_payout_method_field_id' => $fieldId, 'value' => '12345678', 'created_at' => $now, 'updated_at' => $now]);
        $store->update(['food_store_payout_method_id' => $methodId]);

        $driver = Driver::unguarded(fn () => Driver::query()->create([
            'user_id' => $driverUser->id, 'name' => 'Scenario Driver', 'email' => 'driver@scenario.test', 'mobile' => '9000000003',
            'active' => 1, 'approve' => 1, 'transport_type' => 'delivery', 'vehicle_type' => 'bike', 'accepts_courier_delivery' => 1,
        ]));

        return ['customer' => $customer, 'owner' => $owner, 'admin' => $admin, 'store' => $store, 'variant' => $product->variants->first(), 'driver' => $driver];
    }

    private function user(string $name, string $mobile): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $name, 'mobile' => $mobile, 'email' => $mobile.'@scenario.test', 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now()]));
    }

    // ------------------------------------------------------------------ the story

    private function flow(array $w): void
    {
        /** @var User $customer */
        $customer = $w['customer'];
        $owner = $w['owner'];
        $driver = $w['driver'];
        $variantId = $w['variant']->id;
        $headers = ['HTTP_X-Ecommerce-Lat' => '12.97', 'HTTP_X-Ecommerce-Lng' => '77.59'];
        $wallet = fn () => (float) DB::table('user_wallet')->where('user_id', $customer->id)->value('amount_balance');
        $stock = fn () => (int) DB::table('ecommerce_product_variants')->where('id', $variantId)->value('stock_qty');
        $reserved = fn () => (int) DB::table('ecommerce_product_variants')->where('id', $variantId)->value('reserved_qty');

        $this->section('1. A customer buys 3 Tees, paying cash');
        $this->check('the marketplace is reachable by location', $this->api('GET', '/api/v1/ecommerce/products', $customer, [], [], $headers)[0] === 200);
        $this->check('adds to the cart', $this->api('POST', '/api/v1/ecommerce/cart/items', $customer, ['variant_id' => $variantId, 'quantity' => 3], [], $headers)[0] < 300);
        [$s, $quote] = $this->api('GET', '/api/v1/ecommerce/checkout/quote', $customer, [], [], $headers);
        $q = $quote['data'] ?? [];
        $this->check('the quote prices delivery from the real Courier rate card', $s === 200 && ($q['placeable'] ?? false) && $q['totals']['shipping_total'] > 0, json_encode($q['totals'] ?? $quote));
        [$s, $placed] = $this->api('POST', '/api/v1/ecommerce/checkout', $customer, ['client_token' => 'scn-order-1', 'quote_token' => $q['quote_token'] ?? '', 'payment_method' => 'cod', 'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59], [], $headers);
        $this->check('the order is placed', $s === 201 || $s === 200, json_encode($placed));
        $orderId = $placed['data']['id'] ?? null;
        $sub = EcommerceSubOrder::query()->where('ecommerce_order_id', $orderId)->firstOrFail();
        $this->check('stock is held, not yet taken', $reserved() === 3 && $stock() === 20);
        $this->check('the totals add up', abs($sub->total - ($sub->items_total + $sub->shipping_fee + $sub->handling_fee + $sub->platform_fee - $sub->discount_total + $sub->tax_total)) < 0.01);

        $this->section('2. The seller confirms and packs through the seller API');
        $this->check('confirm', $this->api('POST', "/api/v1/ecommerce/store/orders/{$sub->id}/confirm", $owner)[0] === 200);
        [$s, $packed] = $this->api('POST', "/api/v1/ecommerce/store/orders/{$sub->id}/pack", $owner);
        $this->check('pack hands the parcel to Courier', $s === 200 && in_array($packed['data']['status'] ?? '', ['awaiting_courier', 'packed'], true), json_encode($packed));
        $sub->refresh();
        $job = CourierOrder::query()->with('stops')->findOrFail($sub->courier_order_id);
        $this->check('stock is taken from the shelf', $stock() === 17 && $reserved() === 0);
        $this->check('the courier job is platform funded at the price the customer saw', $job->payment_method === 'platform_funded' && abs((float) $job->total_price - (float) $sub->courier_total_price) < 0.01);
        $this->check('the drop-off collects the whole total in cash', abs((float) $job->stops->firstWhere('type', 'dropoff')->cod_amount - (float) $sub->total) < 0.01);

        $this->section('3. A driver collects (seller code) and delivers (customer code)');
        $this->drive($driver, $job, $sub->pickup_code, $sub->delivery_code);
        $sub->refresh();
        $this->check('the share is delivered', $sub->status->value === 'delivered' && $sub->delivered_at !== null);
        $this->check('the driver is paid once', DB::table('driver_wallet_history')->where('transaction_id', $job->id)->count() === 1);
        $this->check('the driver owes the platform the whole cash collected', abs((float) DB::table('driver_cash_ledger')->where('driver_id', $driver->id)->where('entry_type', 'remittance_due')->sum('amount') - (float) $sub->total) < 0.01);
        $this->check('the seller is credited the sale', abs((float) DB::table('ecommerce_seller_ledger')->where('type', 'sale')->sum('amount') - (float) $sub->seller_net) < 0.01);
        $this->check('the customer sees it delivered', ($this->api('GET', "/api/v1/ecommerce/orders/{$orderId}", $customer)[1]['data']['sub_orders'][0]['status'] ?? '') === 'delivered');

        $this->section('4. The customer returns one defective Tee');
        $itemId = $sub->items()->value('id');
        $before = ['wallet' => $wallet(), 'stock' => $stock()];
        [$s, $ret] = $this->api('POST', "/api/v1/ecommerce/sub-orders/{$sub->id}/returns", $customer, ['reason' => 'defective', 'items' => [['item_id' => $itemId, 'quantity' => 1]], 'client_token' => 'scn-return-1'], ['photos' => [$this->photo()]]);
        $this->check('a defect with a photo is approved at once', $s === 201 && ($ret['data']['status'] ?? '') === 'approved', json_encode($ret));
        $return = EcommerceReturnRequest::query()->findOrFail($ret['data']['id'] ?? 0);
        $this->check('the return is not paid before the parcel is back', abs($wallet() - $before['wallet']) < 0.01);
        $rjob = CourierOrder::query()->with('stops')->findOrFail($return->courier_order_id);
        $this->check('a pickup job exists at no charge to the customer', $rjob->payment_method === 'platform_funded' && $rjob->source_type === 'ecommerce_return');
        $this->drive($driver, $rjob, $return->pickup_code, $return->receive_code);
        $this->check('the parcel is back with the seller', $return->refresh()->status->value === 'received');
        [$s, $acc] = $this->api('POST', "/api/v1/ecommerce/store/returns/{$return->id}/accept", $owner, ['resellable' => true]);
        $this->check('the seller accepts it', $s === 200 && ($acc['data']['status'] ?? '') === 'refunded', json_encode($acc));
        $return->refresh();
        $this->check('the customer is refunded exactly the quoted amount, once', abs($wallet() - $before['wallet'] - (float) $return->refund_amount) < 0.01);
        $this->check('the unit is back on the shelf', $stock() === $before['stock'] + 1);
        $this->check('the seller gives the money back', abs((float) DB::table('ecommerce_seller_ledger')->where('ecommerce_return_request_id', $return->id)->sum('amount') + (float) $return->seller_debit + (float) $return->seller_shipping_debit) < 0.01);

        $this->section('5. A wallet order the seller cannot fill, then a payout');
        $this->api('POST', '/api/v1/ecommerce/cart/items', $customer, ['variant_id' => $variantId, 'quantity' => 2], [], $headers);
        $quote2 = $this->api('GET', '/api/v1/ecommerce/checkout/quote', $customer, [], [], $headers)[1]['data'] ?? [];
        $w0 = $wallet();
        [, $p2] = $this->api('POST', '/api/v1/ecommerce/checkout', $customer, ['client_token' => 'scn-order-2', 'quote_token' => $quote2['quote_token'] ?? '', 'payment_method' => 'wallet', 'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59], [], $headers);
        $sub2 = EcommerceSubOrder::query()->where('ecommerce_order_id', $p2['data']['id'] ?? null)->firstOrFail();
        $this->check('the wallet is charged the total', abs($w0 - $wallet() - (float) $sub2->total) < 0.01);
        $this->api('POST', "/api/v1/ecommerce/store/orders/{$sub2->id}/reject", $owner, ['reason' => 'Out of stock today']);
        $this->check('a rejection refunds the whole order and frees the stock', abs($wallet() - $w0) < 0.01 && $reserved() === 0);

        $batch = app(EcommercePayoutService::class)->build($w['store']->id);
        $this->check('a payout batch is built from the sale less the return', $batch !== null);
        if ($batch) {
            $expected = (float) DB::table('ecommerce_seller_ledger')->sum('amount');
            $this->check('the batch equals what the ledger says is owed', abs((float) $batch->amount - $expected) < 0.01, "{$batch->amount} vs {$expected}");
            app(EcommercePayoutService::class)->markPaid($batch->id, 'SCN-UTR-1', $w['admin']->id);
            $this->check('nothing is left to pay', app(\Modules\Ecommerce\Services\EcommerceSellerLedgerService::class)->summary($w['store']->id)['balance'] === 0.0);
        }

        $this->section('6. The checks and the reports agree');
        $report = app(EcommerceHealthService::class)->run();
        $this->check('the health check finds nothing wrong', $report['ok'], json_encode($report['findings']));
        $ledger = app(EcommerceReportService::class)->build('payouts', null, null)['totals']['ledger'];
        $this->check('the books close: ledger = paid + pending + owed', abs($ledger['all_time_total'] - ($ledger['paid'] + $ledger['in_pending_batches'] + $ledger['owed_not_yet_batched'])) < 0.01, json_encode($ledger));
        $sales = app(EcommerceReportService::class)->build('sales', null, null)['totals'];
        $this->check('the sales report counts the delivered order and the refunds', (float) $sales['delivered'] === 1.0 && $sales['refunded'] >= (float) $return->refund_amount + (float) $sub2->total - 0.01, json_encode($sales));
    }

    /** The driver goes through pickup (entering [$pickupCode]) and drop-off (entering [$dropCode]) of [$job]. */
    private function drive(Driver $driver, CourierOrder $job, string $pickupCode, string $dropCode): void
    {
        app(CourierPoolService::class)->claim($driver, $job->id);
        $stops = app(CourierStopService::class);
        $job->load('stops');
        foreach (['pickup' => $pickupCode, 'dropoff' => $dropCode] as $type => $code) {
            $stop = $job->stops->firstWhere('type', $type);
            $stops->arrive($driver, $stop->id, (float) $stop->latitude, (float) $stop->longitude, 5.0);
            $stops->complete($driver, $stop->id, [['type' => 'otp', 'value' => $code]]);
        }
    }

    // ------------------------------------------------------------------ plumbing

    /** @return array{0: int, 1: array<string, mixed>} */
    private function api(string $method, string $uri, User $user, array $data = [], array $files = [], array $server = []): array
    {
        app('auth')->forgetGuards();
        app()->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        $token = $user->createToken('scenario')->plainTextToken;
        $multipart = $files !== [];
        $server += ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token];
        $request = $multipart || $method === 'GET'
            ? Request::create($uri, $method, $data, [], $files, $server + ($multipart ? ['CONTENT_TYPE' => 'multipart/form-data'] : []))
            : Request::create($uri, $method, [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode($data));
        $response = app(Kernel::class)->handle($request);

        return [$response->getStatusCode(), json_decode($response->getContent(), true) ?? []];
    }

    private function photo(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'scn').'.png';
        $img = imagecreatetruecolor(16, 16);
        imagepng($img, $path);

        return new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    private function section(string $title): void
    {
        $this->line('');
        $this->line("<options=bold>{$title}</>");
    }

    private function check(string $what, bool $ok, string $detail = ''): void
    {
        $this->checks++;
        if (! $ok) {
            $this->failures++;
        }
        $this->line(($ok ? '  <info>PASS</info> ' : '  <error>FAIL</error> ').$what.(! $ok && $detail !== '' ? "\n         ".mb_substr($detail, 0, 400) : ''));
    }
}
