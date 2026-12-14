<?php

namespace Modules\Ecommerce\Services;

use App\Jobs\Notifications\SendPushNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Database;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-LowStockAlert
 *
 * Tells a seller when a variant's available stock crosses down through the low-stock threshold or
 * hits zero. It fires once per crossing (comparing available stock before and after a change), so
 * a variant sitting at 2 units does not nag on every further sale.
 */
class EcommerceLowStockAlertService
{
    public const TYPE_LOW = 'low_stock';

    public const TYPE_OUT = 'out_of_stock';

    public function __construct(private readonly Database $database)
    {
    }

    /**
     * What (if anything) a change from `$before` to `$after` available units should alert.
     *
     * @return self::TYPE_*|null
     */
    public static function crossing(int $before, int $after, int $threshold): ?string
    {
        if ($after <= 0 && $before > 0) {
            return self::TYPE_OUT;
        }

        if ($threshold > 0 && $after > 0 && $after <= $threshold && $before > $threshold) {
            return self::TYPE_LOW;
        }

        return null;
    }

    /** Alert for one variant whose availability changed. Never throws. */
    public function notify(EcommerceProductVariant $variant, string $type, int $available): void
    {
        if (! $this->enabled()) {
            return;
        }

        try {
            $variant->loadMissing(['product:id,name,ecommerce_store_id', 'optionValues']);
            $store = EcommerceStore::query()->with('user:id,name,fcm_token')->find($variant->ecommerce_store_id);
            if (! $store) {
                return;
            }

            $name = trim($variant->product?->name.' '.($variant->optionLabel() ? '('.$variant->optionLabel().')' : ''));
            $title = $type === self::TYPE_OUT ? 'Out of stock' : 'Running low';
            $body = $type === self::TYPE_OUT
                ? "{$name} ({$variant->sku}) is out of stock."
                : "{$name} ({$variant->sku}) has only {$available} left.";

            $this->writeFeed($store->id, $variant, $type, $title, $body, $available);

            if (! empty($store->user?->fcm_token)) {
                dispatch(new SendPushNotification($store->user, $title, $body, [
                    'type' => $type,
                    'store_id' => (string) $store->id,
                    'product_id' => (string) $variant->ecommerce_product_id,
                    'variant_id' => (string) $variant->id,
                    'vertical' => 'ecommerce',
                ]));
            }
        } catch (\Throwable $e) {
            Log::warning('Ecommerce low-stock alert failed', ['variant_id' => $variant->id, 'message' => $e->getMessage()]);
        }
    }

    private function writeFeed(int $storeId, EcommerceProductVariant $variant, string $type, string $title, string $body, int $available): void
    {
        try {
            $eventId = Str::uuid()->toString();
            $this->database->getReference("ecommerce-store-notifications/{$storeId}/{$eventId}")->set([
                'id' => $eventId,
                'type' => $type,
                'product_id' => $variant->ecommerce_product_id,
                'variant_id' => $variant->id,
                'sku' => $variant->sku,
                'available' => $available,
                'title' => $title,
                'body' => $body,
                'read' => false,
                'updated_at' => (int) round(microtime(true) * 1000),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Ecommerce low-stock Firebase write failed', ['store_id' => $storeId, 'message' => $e->getMessage()]);
        }
    }

    private function enabled(): bool
    {
        $setting = get_settings('ecommerce_store_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }
}
