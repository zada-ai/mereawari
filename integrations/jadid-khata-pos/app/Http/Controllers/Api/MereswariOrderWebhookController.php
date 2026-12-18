<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MereswariConnection;
use App\Models\MereswariOrderReceipt;
use App\Product;
use App\VariationLocationDetails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MereswariOrderWebhookController extends Controller
{
    /**
     * Phase 2: Receive HMAC-SHA256 signed online orders from MereSwari VPS.
     * Idempotent by (business_id, mereswari_order_id) and deducts POS stock for matched products.
     */
    public function receive(Request $request): JsonResponse
    {
        $apiKey = trim((string) $request->header('X-MS-Api-Key', ''));
        $timestamp = trim((string) $request->header('X-MS-Timestamp', ''));
        $signature = trim((string) $request->header('X-MS-Signature', ''));

        if ($apiKey === '' || $signature === '') {
            return response()->json(['success' => false, 'message' => 'Missing MereSwari auth headers.'], 401);
        }

        $conn = MereswariConnection::query()
            ->where('api_key', $apiKey)
            ->where('is_active', true)
            ->first();

        if (! $conn) {
            return response()->json(['success' => false, 'message' => 'Unknown or inactive connection.'], 403);
        }

        if ($timestamp !== '' && (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300)) {
            return response()->json(['success' => false, 'message' => 'Expired timestamp.'], 401);
        }

        $rawBody = (string) $request->getContent();
        $signedPayload = $timestamp !== '' ? "{$timestamp}.{$rawBody}" : $rawBody;
        $expected = hash_hmac('sha256', $signedPayload, (string) $conn->webhook_secret);
        $provided = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

        if (! hash_equals($expected, $provided)) {
            return response()->json(['success' => false, 'message' => 'Invalid signature.'], 401);
        }

        $payload = $request->all();
        $orderId = trim((string) ($payload['order_id'] ?? $payload['order_number'] ?? ''));

        if ($orderId === '') {
            return response()->json(['success' => false, 'message' => 'order_id is required.'], 422);
        }

        $existing = MereswariOrderReceipt::query()
            ->where('business_id', $conn->business_id)
            ->where('mereswari_order_id', $orderId)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'status' => 'already_received',
                'receipt_id' => $existing->id,
            ], 200);
        }

        $receipt = DB::transaction(function () use ($conn, $orderId, $payload) {
            $receipt = MereswariOrderReceipt::query()->create([
                'business_id' => $conn->business_id,
                'connection_id' => $conn->id,
                'mereswari_order_id' => $orderId,
                'vertical' => (string) ($payload['vertical'] ?? ''),
                'status' => 'received',
                'payload' => $payload,
            ]);

            // Deduct POS stock for matched items
            foreach ((array) ($payload['items'] ?? []) as $item) {
                $qty = max(0, (float) ($item['qty'] ?? $item['quantity'] ?? 0));
                if ($qty <= 0) {
                    continue;
                }

                $product = null;
                if (! empty($item['jk_id'])) {
                    $product = Product::query()
                        ->where('business_id', $conn->business_id)
                        ->where('id', (int) $item['jk_id'])
                        ->first();
                }
                if (! $product && ! empty($item['sku'])) {
                    $product = Product::query()
                        ->where('business_id', $conn->business_id)
                        ->where('sku', (string) $item['sku'])
                        ->first();
                }

                if ($product && $product->enable_stock) {
                    $vldQuery = VariationLocationDetails::query()->where('product_id', $product->id);
                    if ($conn->location_id) {
                        $vldQuery->where('location_id', $conn->location_id);
                    }
                    $vld = $vldQuery->first();
                    if ($vld) {
                        $vld->qty_available = max(0, (float) $vld->qty_available - $qty);
                        $vld->save();
                    }
                }
            }

            return $receipt;
        });

        Log::info('MereSwari order webhook received', [
            'business_id' => $conn->business_id,
            'order_id' => $orderId,
            'receipt_id' => $receipt->id,
        ]);

        return response()->json([
            'success' => true,
            'status' => 'received',
            'receipt_id' => $receipt->id,
        ], 201);
    }
}
