<?php

namespace Modules\Courier\Http\Controllers\Api\V1\Driver;

use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Closure;
use Illuminate\Http\JsonResponse;
use Modules\Courier\Exceptions\CourierException;

/**
 * @group Courier-Api-Driver
 *
 * Shared driver resolution and domain-error mapping for courier driver endpoints.
 */
abstract class CourierApiController extends Controller
{
    protected function driver(): Driver
    {
        $driver = auth()->user()?->driver;
        abort_unless($driver, 403, 'Driver account required');

        return $driver;
    }

    /** Run a service call; map CourierException to {success:false, error_code, message}. */
    protected function attempt(Closure $callback): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => $callback()]);
        } catch (CourierException $e) {
            return response()->json(
                ['success' => false, 'error_code' => $e->errorCode, 'message' => $e->getMessage()],
                $e->httpStatus
            );
        }
    }
}
