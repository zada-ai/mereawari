<?php

namespace App\Http\Controllers;

use App\Services\Firebase\RealtimeTokenService;
use Illuminate\Http\JsonResponse;

/**
 * Firebase custom token for the signed-in user (mobile API: Sanctum token; web panels: session).
 * The client calls signInWithCustomToken() with it, after which the Realtime Database rules apply to
 * its claims. No token is ever issued to an unauthenticated caller.
 */
class FirebaseTokenController extends Controller
{
    public function __invoke(RealtimeTokenService $service): JsonResponse
    {
        $user = auth()->user();

        if (! $user || ! $user->isActive()) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        try {
            return response()->json([
                'success' => true,
                'message' => 'success',
                'token' => $service->tokenFor($user),
            ], 200, ['Cache-Control' => 'no-store']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Unable to create a realtime session'], 503);
        }
    }
}
