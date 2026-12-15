<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Exceptions\EcommerceShippingException;

/**
 * @group Ecommerce-Service-DeliveryEstimate
 *
 * What the product page's "Delivery & Services" card says for one product and one customer location: whether the
 * seller delivers there, what the courier would charge, how long it usually takes, and whether cash on delivery is
 * on offer. An estimate, not a promise - the courier pool does not guarantee a time - so the time is returned as
 * minutes (packing + travel + a buffer) for the app to word as "usually about N hrs".
 */
class EcommerceDeliveryEstimateService
{
    /** Minutes of travel per kilometre when the setting is not set. */
    public const DEFAULT_MINUTES_PER_KM = 4.0;

    /** Minutes added for pick-up and hand-over when the setting is not set. */
    public const DEFAULT_BUFFER_MINS = 30;

    public function __construct(
        private readonly EcommerceShippingQuoter $shipping,
        private readonly EcommerceParcelService $parcels,
        private readonly EcommerceCustomerRiskService $risk,
    ) {
    }

    /**
     * @param  array{lat: float, lng: float}  $location  the customer's delivery location
     * @return array<string, mixed>
     */
    public function estimate(EcommerceProduct $product, array $location, ?string $zoneId, ?User $user, ?int $variantId = null, int $quantity = 1): array
    {
        $store = $product->store;
        $variants = $product->variants->where('is_active', true);
        $variant = $variantId !== null ? $variants->firstWhere('id', $variantId) : null;
        $variant ??= $variants->filter(fn (EcommerceProductVariant $v) => $v->available_qty > 0)->sortBy('price')->first() ?? $variants->sortBy('price')->first();
        $quantity = max(1, min($quantity, 20));
        $itemsTotal = $variant ? round((float) $variant->price * $quantity, 2) : 0.0;
        $handling = round((float) $store->handling_fee, 2);
        $threshold = (float) $store->free_shipping_threshold;

        $shippingCost = null;
        $distanceKm = null;
        $shippingError = null;

        if ($store->latitude === null || $store->longitude === null || $variant === null) {
            $shippingError = 'shipping_unavailable';
        } else {
            try {
                $parcel = $this->parcels->build(collect([['variant' => $variant, 'product' => $product, 'quantity' => $quantity]]));
                $rate = $this->shipping->quote(['lat' => (float) $store->latitude, 'lng' => (float) $store->longitude], $location, $parcel['parcel'], $zoneId);
                $shippingCost = $rate['fee'];
                $distanceKm = $rate['distance_km'];
            } catch (EcommerceShippingException $e) {
                $shippingError = $e->errorCode;
            }
        }

        $packing = (int) $store->preparation_time_mins;
        $free = $shippingError === null && $threshold > 0 && $itemsTotal >= $threshold;

        return [
            'serviceable' => true,
            'shipping_cost' => $shippingCost,
            'shipping_fee' => $shippingCost === null ? null : ($free ? 0.0 : $shippingCost),
            'free_shipping_applied' => $free,
            'free_shipping_threshold' => $threshold > 0 ? $threshold : null,
            'shipping_error' => $shippingError,
            'distance_km' => $distanceKm,
            'dispatch_in_mins' => $packing,
            'eta_mins' => $distanceKm === null ? null : $this->etaMinutes($packing, $distanceKm),
            'cod' => $this->cod($user, $itemsTotal + $handling + (float) ($free ? 0 : $shippingCost)),
        ];
    }

    /** Packing + travel + buffer, rounded up to 5 minutes. */
    public function etaMinutes(int $packingMins, float $distanceKm): int
    {
        $perKm = $this->setting('ecommerce_eta_minutes_per_km', self::DEFAULT_MINUTES_PER_KM);
        $buffer = $this->setting('ecommerce_eta_buffer_mins', (float) self::DEFAULT_BUFFER_MINS);

        return (int) (ceil(($packingMins + $distanceKm * $perKm + $buffer) / 5) * 5);
    }

    /** @return array{available: bool, reason: ?string} */
    private function cod(?User $user, float $grandTotal): array
    {
        if ($user === null) {
            return ['available' => true, 'reason' => null];   // signed-in rules (limits, pauses) apply at checkout
        }
        $cod = $this->risk->cod($user, round($grandTotal, 2));

        return ['available' => (bool) $cod['available'], 'reason' => $cod['reason']];
    }

    private function setting(string $name, float $default): float
    {
        $value = get_settings($name);

        return is_numeric($value) && (float) $value >= 0 ? (float) $value : $default;
    }
}
