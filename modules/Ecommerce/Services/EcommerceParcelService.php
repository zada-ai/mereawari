<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Collection;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * @group Ecommerce-Service-Parcel
 *
 * One parcel per seller sub-order. How it is sized follows the setting `ecommerce_parcel_size_rule`:
 *   largest      - the single heaviest item decides weight (dimensions are the largest on each axis);
 *   total_weight - the combined weight of every unit decides.
 * Unknown weights/dimensions are simply left out so Courier falls back to its smallest tier.
 */
class EcommerceParcelService
{
    public const RULE_LARGEST = 'largest';

    public const RULE_TOTAL_WEIGHT = 'total_weight';

    /**
     * @param  Collection<int, array{variant: EcommerceProductVariant, product: EcommerceProduct, quantity: int}>  $lines
     * @return array{parcel: array<string, float>, total_weight_grams: ?int}
     */
    public function build(Collection $lines): array
    {
        $unitWeights = [];
        $totalGrams = 0;
        $anyWeight = false;
        $dims = ['length_cm' => null, 'width_cm' => null, 'height_cm' => null];

        foreach ($lines as $line) {
            $grams = $line['variant']->weight_grams ?? $line['product']->weight_grams;
            if ($grams !== null) {
                $anyWeight = true;
                $unitWeights[] = (int) $grams;
                $totalGrams += (int) $grams * $line['quantity'];
            }
            foreach (array_keys($dims) as $axis) {
                $value = $line['product']->{$axis};
                if ($value !== null && ($dims[$axis] === null || $value > $dims[$axis])) {
                    $dims[$axis] = (float) $value;
                }
            }
        }

        $parcel = [];
        if ($anyWeight) {
            $grams = $this->rule() === self::RULE_TOTAL_WEIGHT ? $totalGrams : max($unitWeights);
            $parcel['weight_kg'] = round($grams / 1000, 3);
        }
        foreach ($dims as $axis => $value) {
            if ($value !== null) {
                $parcel[$axis] = $value;
            }
        }

        return ['parcel' => $parcel, 'total_weight_grams' => $anyWeight ? $totalGrams : null];
    }

    public function rule(): string
    {
        return get_settings('ecommerce_parcel_size_rule') === self::RULE_TOTAL_WEIGHT ? self::RULE_TOTAL_WEIGHT : self::RULE_LARGEST;
    }
}
