<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\MockLocationDetection;
use Illuminate\Http\Request;

class MockLocationDetectionController extends BaseController
{
    /**
     * Record mock location detection.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'driver_id' => 'nullable|exists:drivers,id',
            'user_id'   => 'nullable|exists:users,id',
        ]);

        if (empty($data['driver_id']) && empty($data['user_id'])) {
            return $this->respondBadRequest('driver_id_or_user_id_required');
        }

        $detection = MockLocationDetection::firstOrCreate(
            [
                'driver_id' => $data['driver_id'] ?? null,
                'user_id'   => $data['user_id'] ?? null,
            ],
            ['count' => 0]
        );

        $detection->increment('count');

        return $this->respondSuccess($detection, 'mock_location_recorded');
    }
}
