<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierCodLedgerService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * An install without the FoodDelivery module has no shared cash ledger. Courier must then refuse
 * anything involving cash rather than let the platform's share go uncollected.
 */
class CourierNoCashLedgerTest extends CourierTestCase
{
    protected bool $withoutCashLedger = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
    }

    public function test_the_ledger_reports_itself_unavailable(): void
    {
        $this->assertFalse(app(CourierCodLedgerService::class)->isAvailable());
        $this->assertFalse(\Schema::hasTable('driver_cash_ledger'));
    }

    public function test_cash_jobs_are_refused_up_front(): void
    {
        try {
            $this->createJob(['payment_method' => 'cash']);
            $this->fail('Cash must be refused');
        } catch (CourierException $e) {
            $this->assertSame('cash_unavailable', $e->errorCode);
        }
        $this->assertSame(0, CourierOrder::count());
    }

    public function test_goods_cash_is_refused_even_when_the_fee_is_prepaid(): void
    {
        $customer = $this->makeCustomer(1000);
        $payload = $this->jobPayload(['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $payload['stops'][1]['cod_amount'] = 100;

        try {
            app(CourierOrderService::class)->create($payload);
            $this->fail('Goods cash must be refused');
        } catch (CourierException $e) {
            $this->assertSame('cash_unavailable', $e->errorCode);
        }
        $this->assertEquals(1000, $this->walletBalance($customer->id), 'nothing may be charged for a refused order');
    }

    public function test_prepaid_jobs_without_cash_still_work(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->createJob(['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertTrue((bool) $order->is_paid);
    }

    public function test_the_customer_app_is_only_offered_wallet(): void
    {
        $this->setting('courier-delivery-addon', '1');
        Sanctum::actingAs($this->makeCustomer(100));

        $this->getJson('/api/v1/courier/config')->assertOk()->assertJsonPath('data.payment_methods', ['wallet']);
    }
}
