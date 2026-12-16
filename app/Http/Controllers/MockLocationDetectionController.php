<?php

namespace App\Http\Controllers;

use App\Models\MockLocationDetection;
use Inertia\Inertia;

class MockLocationDetectionController extends Controller
{
    /**
     * Display a listing of the detections.
     */
    public function index()
    {
        $detections = MockLocationDetection::with(['driver', 'user'])->get();

        return Inertia::render('pages/mock_location_detections/index', [
            'detections' => $detections,
        ]);
    }
}
