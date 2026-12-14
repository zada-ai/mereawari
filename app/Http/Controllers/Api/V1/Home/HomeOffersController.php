<?php

namespace App\Http\Controllers\Api\V1\Home;

use App\Http\Controllers\Controller;
use App\Services\HomeOffersService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Api-Home-Offers
 *
 * Promo codes across food, grocery, pharmacy, marketplace and courier, for the Home screen's deals strip.
 */
class HomeOffersController extends Controller
{
    public function __construct(private readonly HomeOffersService $offers)
    {
    }

    /**
     * Usable promo codes. Public; when a customer token is sent, codes they have used up are left out.
     *
     * @queryParam limit integer optional How many offers (1-30). Example: 20
     */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:'.HomeOffersService::MAX_LIMIT]]);
        $userId = $request->user('sanctum')?->id;

        return response()->json([
            'success' => true,
            'data' => $this->offers->forCustomer($userId, (int) ($v['limit'] ?? 20)),
        ]);
    }
}
