<?php

namespace Tests\Unit\Courier;

use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Services\CourierQuoteService;
use Modules\Courier\Services\CourierSettingsService;
use PHPUnit\Framework\TestCase;

class CourierPricingMathTest extends TestCase
{
    private function rule(array $attrs = []): CourierPricingRule
    {
        return new CourierPricingRule($attrs + [
            'base_fare' => 50, 'base_distance_km' => 2, 'per_km_fare' => 10, 'per_extra_stop_fare' => 15,
            'min_fare' => 0, 'express_multiplier' => 1.5, 'platform_commission_percent' => 20, 'cod_fee_percent' => 0,
        ]);
    }

    private function quotes(): CourierQuoteService
    {
        return new CourierQuoteService(new CourierSettingsService());
    }

    public function test_base_plus_distance_beyond_included_km(): void
    {
        $p = $this->quotes()->price($this->rule(), 5.0, 0, 0);

        $this->assertSame(50.0, $p['base_fare']);
        $this->assertSame(30.0, $p['distance_fare']); // (5 - 2) * 10
        $this->assertSame(80.0, $p['total_price']);
        $this->assertSame(16.0, $p['platform_amount']);
        $this->assertSame(64.0, $p['driver_amount']);
    }

    public function test_distance_inside_included_km_is_free(): void
    {
        $this->assertSame(0.0, $this->quotes()->price($this->rule(), 1.5, 0, 0)['distance_fare']);
    }

    public function test_extra_stops_and_size_fare_add_on(): void
    {
        $p = $this->quotes()->price($this->rule(), 2.0, 2, 40);

        $this->assertSame(30.0, $p['extra_stop_fare']);
        $this->assertSame(40.0, $p['size_fare']);
        $this->assertSame(120.0, $p['total_price']); // 50 + 0 + 30 + 40
    }

    public function test_express_multiplies_base_and_distance_only(): void
    {
        $p = $this->quotes()->price($this->rule(), 4.0, 1, 10, 0, true);

        $this->assertSame(75.0, $p['base_fare']);       // 50 * 1.5
        $this->assertSame(30.0, $p['distance_fare']);   // (4-2)*10 = 20 * 1.5
        $this->assertSame(15.0, $p['extra_stop_fare']); // not multiplied
        $this->assertSame(130.0, $p['total_price']);
    }

    public function test_minimum_fare_tops_up_through_surcharge(): void
    {
        $p = $this->quotes()->price($this->rule(['min_fare' => 100]), 1.0, 0, 0);

        $this->assertSame(50.0, $p['surcharge']);
        $this->assertSame(100.0, $p['total_price']);
    }

    public function test_cod_fee_and_tax_and_components_sum_to_total(): void
    {
        $p = $this->quotes()->price($this->rule(['cod_fee_percent' => 2]), 4.0, 0, 0, 1000, false, 10);

        $this->assertSame(20.0, $p['surcharge']); // 2% of 1000
        $sum = $p['base_fare'] + $p['distance_fare'] + $p['extra_stop_fare'] + $p['size_fare'] + $p['surcharge'] - $p['discount'] + $p['service_tax'];
        $this->assertEqualsWithDelta($p['total_price'], $sum, 0.01);
        $this->assertSame(9.0, $p['service_tax']); // 10% of (50+20+20)
    }
}
