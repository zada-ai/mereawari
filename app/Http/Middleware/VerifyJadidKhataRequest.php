<?php

namespace App\Http\Middleware;

use App\Models\Integration\JadidKhataConnection;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyJadidKhataRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = trim((string) (
            $request->header('X-JK-Api-Key')
            ?: $request->bearerToken()
            ?: ''
        ));

        if ($apiKey === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing X-JK-Api-Key header.',
            ], 401);
        }

        $connection = JadidKhataConnection::query()
            ->where('api_key', $apiKey)
            ->first();

        if (! $connection || ! $connection->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or inactive Jadid Khata connection.',
            ], 403);
        }

        $signature = trim((string) $request->header('X-JK-Signature', ''));
        $timestamp = trim((string) $request->header('X-JK-Timestamp', ''));

        if ($signature === '') {
            return response()->json([
                'success' => false,
                'message' => 'Missing X-JK-Signature HMAC header.',
            ], 401);
        }

        // Prevent replay attacks when timestamp header is supplied (±5 minutes window)
        if ($timestamp !== '') {
            if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
                return response()->json([
                    'success' => false,
                    'message' => 'Request timestamp expired or invalid.',
                ], 401);
            }
        }

        $rawBody = (string) $request->getContent();
        $signedPayload = $timestamp !== '' ? "{$timestamp}.{$rawBody}" : $rawBody;
        $expected = hash_hmac('sha256', $signedPayload, (string) $connection->webhook_secret);

        // Strip optional "sha256=" prefix
        $provided = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

        if (! hash_equals($expected, $provided)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid HMAC signature.',
            ], 401);
        }

        $request->attributes->set('jk_connection', $connection);

        return $next($request);
    }
}
