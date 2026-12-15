<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPromoCode;
use Modules\Courier\Services\CourierInvoicePresenter;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierInvoiceTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
        \Schema::table('users', function ($t) {
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        $this->withoutMiddleware();
        Sanctum::actingAs($this->makeCustomer(0, 'Admin'));
    }

    private function deliver(array $extra = []): CourierOrder
    {
        $customer = $this->makeCustomer(0, 'Cara Lee');
        $order = app(CourierOrderService::class)->create($this->jobPayload($extra) + ['user_id' => $customer->id, 'payment_method' => 'cash']);
        $driver = $this->makeDriver(['name' => 'Asha Rao']);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        foreach ($claimed->stops->where('type', 'pickup') as $p) {
            $stops->arrive($driver, $p->id);
            $stops->complete($driver, $p->id);
        }
        foreach ($claimed->stops->where('type', 'dropoff') as $d) {
            $stops->arrive($driver, $d->id);
            $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    public function test_a_delivered_job_has_a_customer_invoice_with_the_fare_lines_and_total(): void
    {
        CourierPromoCode::query()->create(['code' => 'SAVE20', 'type' => 'percent', 'value' => 20, 'active' => true]);
        $order = $this->deliver(['promo_code' => 'SAVE20']);

        $html = $this->get("/courier/admin/orders/{$order->id}/invoice")->assertOk()->getContent();

        $this->assertStringContainsString($order->order_no, $html);
        $this->assertStringContainsString('Cara Lee', $html);
        $this->assertStringContainsString('Asha Rao', $html);
        $this->assertStringContainsString(number_format((float) $order->total_price, 2), $html);
        $this->assertStringContainsString('Base fare', $html);
        $this->assertStringContainsString('SAVE20', $html);
        $this->assertStringContainsString('Pickup', $html);
        $this->assertStringContainsString('Drop-off', $html);
        $this->assertStringNotContainsString('Platform share', $html, 'the customer never sees the platform split');
    }

    public function test_the_driver_statement_shows_the_earnings_and_split(): void
    {
        $order = $this->deliver();

        $html = $this->get("/courier/admin/orders/{$order->id}/invoice?type=driver")->assertOk()->getContent();

        $this->assertStringContainsString('Driver statement', $html);
        $this->assertStringContainsString('Asha Rao', $html);
        $this->assertStringContainsString('Platform share', $html);
        $this->assertStringContainsString(number_format((float) $order->driver_amount, 2), $html);
        $this->assertStringContainsString('collected by the driver', $html, 'a cash job');
    }

    public function test_a_job_that_is_not_delivered_has_no_invoice(): void
    {
        $customer = $this->makeCustomer(0);
        $open = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $customer->id, 'payment_method' => 'cash']);

        $this->getJson("/courier/admin/orders/{$open->id}/invoice")->assertStatus(422);
        $this->getJson("/courier/admin/orders/{$open->id}/invoice?type=driver")->assertStatus(422);

        app(CourierOrderService::class)->cancel($open->fresh(), null, 'customer');
        $this->getJson("/courier/admin/orders/{$open->id}/invoice")->assertStatus(422);
    }

    public function test_an_unknown_type_or_job_is_refused(): void
    {
        $order = $this->deliver();

        $this->getJson("/courier/admin/orders/{$order->id}/invoice?type=bogus")->assertStatus(400);
        $this->getJson('/courier/admin/orders/00000000-0000-0000-0000-000000000000/invoice')->assertStatus(404);
    }

    public function test_a_job_without_a_driver_has_no_driver_statement(): void
    {
        $order = $this->deliver();
        CourierOrder::whereKey($order->id)->update(['claimed_by_driver_id' => null]);

        $presenter = app(CourierInvoicePresenter::class);
        $this->assertTrue($presenter->canDownloadCustomerInvoice($order->fresh()));
        $this->assertFalse($presenter->canDownloadDriverInvoice($order->fresh()));
        $this->getJson("/courier/admin/orders/{$order->id}/invoice?type=driver")->assertStatus(422);
    }

    public function test_the_order_page_offers_the_invoices_only_when_they_exist(): void
    {
        $delivered = $this->deliver();
        $customer = $this->makeCustomer(0);
        $open = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $customer->id, 'payment_method' => 'cash']);
        $controller = app(\Modules\Courier\Http\Controllers\Admin\CourierOrderController::class);
        $props = function (CourierOrder $o) use ($controller) {
            $m = new \ReflectionMethod($controller, 'detail');

            return $m->invoke($controller, $o->fresh(['user', 'driver', 'stops.proofs', 'parcels.sizeTier', 'parcels.category.translations', 'rating', 'claimHistory', 'returnOf', 'returnJobs']))['invoice'];
        };

        $done = $props($delivered);
        $this->assertSame("/courier/admin/orders/{$delivered->id}/invoice?type=user", $done['customer_url']);
        $this->assertSame("/courier/admin/orders/{$delivered->id}/invoice?type=driver", $done['driver_url']);
        $this->assertSame(['customer_url' => null, 'driver_url' => null], $props($open));
    }

    public function test_invoices_are_admin_only_not_in_dispatcher_pro(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('courier.admin.orders.invoice'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('courier.pro.orders.invoice'));
    }
}
