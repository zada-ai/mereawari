<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Support\CourierJobPresenter;

class CourierPresenterTest extends CourierTestCase
{
    public function test_driver_payload_never_contains_the_delivery_otp(): void
    {
        $this->seedPricing();
        $order = $this->createJob();
        $otp = $order->stops[1]->otp;
        $this->assertNotEmpty($otp);

        $detail = CourierJobPresenter::detail($order);
        foreach ($detail['stops'] as $stop) {
            $this->assertArrayNotHasKey('otp', $stop);
        }

        $json = json_encode([$detail, CourierJobPresenter::card($order)]);
        $this->assertStringNotContainsString('"'.$otp.'"', $json);
        $this->assertStringNotContainsString(':'.$otp.',', $json);
    }
}
