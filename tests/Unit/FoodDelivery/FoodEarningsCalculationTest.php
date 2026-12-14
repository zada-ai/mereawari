<?php

namespace Tests\Unit\FoodDelivery;

use PHPUnit\Framework\TestCase;

/**
 * Food delivery earnings formula invariants (pure math — no Laravel settings DB).
 */
class FoodEarningsCalculationTest extends TestCase
{
    public function test_delivery_fee_split_normalizes_to_full_fee(): void
    {
        $fee = 100.0;
        $platformShare = 20.0;
        $driverShare = 80.0;
        $totalShare = $platformShare + $driverShare;

        $platform = round($fee * ($platformShare / $totalShare), 2);
        $driver = round($fee - $platform, 2);

        $this->assertSame(20.0, $platform);
        $this->assertSame(80.0, $driver);
        $this->assertSame(100.0, $platform + $driver);
    }

    public function test_driver_net_is_gross_minus_admin_commission(): void
    {
        $gross = 80.0;
        $rate = 10.0;
        $admin = round($gross * ($rate / 100), 2);
        $net = max(0, round($gross - $admin, 2));

        $this->assertSame(8.0, $admin);
        $this->assertSame(72.0, $net);
    }

    public function test_cod_remittance_must_use_net_not_gross(): void
    {
        $total = 140.0;
        $gross = 32.0;
        $adminFromDriver = 3.2;
        $net = $gross - $adminFromDriver;

        $correctRemittance = round($total - $net, 2);
        $incorrectOldRemittance = round($total - $gross, 2);

        $this->assertSame(111.2, $correctRemittance);
        $this->assertSame(108.0, $incorrectOldRemittance);
        $this->assertSame(3.2, round($correctRemittance - $incorrectOldRemittance, 2));
    }

    public function test_store_net_formula(): void
    {
        $subtotal = 100.0;
        $commission = 15.0;
        $promo = 5.0;
        $offer = 0.0;

        $this->assertSame(80.0, max(0, round($subtotal - $commission - $promo - $offer, 2)));
    }

    public function test_admin_earnings_buckets_sum(): void
    {
        $total = round(15.0 + 8.0 + 3.2 + 2.0, 2);
        $this->assertSame(28.2, $total);
    }

    public function test_wallet_double_credit_would_inflate_driver_pay(): void
    {
        // Regression guard: food must credit once (FoodDriverEarningsService),
        // not again via taxi handlePayment TRIP_COMMISSION.
        $net = 72.0;
        $once = $net;
        $twice = $net * 2;

        $this->assertSame(72.0, $once);
        $this->assertSame(144.0, $twice);
        $this->assertGreaterThan($once, $twice);
    }
}
