<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\ResolvesCustomerZone;
use Modules\Ecommerce\Services\EcommerceDiscoveryService;

/**
 * @group Ecommerce-Api-Home
 *
 * Marketplace home: banners, categories, brands, new arrivals and deals for the customer's zone.
 */
class HomeController extends Controller
{
    use FormatsEcommerceApiResponse;
    use ResolvesCustomerZone;

    public function __construct(private readonly EcommerceDiscoveryService $discovery)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $zone = $this->customerZone($request);

        return $this->success($this->discovery->home($zone['zone_id'], $request->user('sanctum')?->id), $this->zoneMeta($zone));
    }
}
