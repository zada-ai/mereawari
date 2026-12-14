<?php

namespace Tests\Feature\Home;

use Illuminate\Support\Collection;
use Mockery;
use Modules\Grocery\Models\GroceryCartItem;
use Modules\Grocery\Services\GroceryCheckoutQuoteService;
use Modules\Grocery\Transformers\GroceryCartTransformer;
use Modules\Pharmacy\Models\PharmacyCartItem;
use Modules\Pharmacy\Services\PharmacyCheckoutQuoteService;
use Modules\Pharmacy\Transformers\PharmacyCartTransformer;
use Tests\TestCase;

/**
 * The cart bar on the grocery and pharmacy homes says how much the discounts save: shelf price minus the price
 * charged, per unit, times quantity. Nothing saved is nothing shown.
 */
class CartSavedTotalTest extends TestCase
{
    /** @param class-string $itemClass */
    private function line(string $itemClass, int $qty, float $unit, ?float $list): object
    {
        $line = new $itemClass();
        $line->forceFill(['id' => 1, 'quantity' => $qty, 'name' => 'X', 'unit_price' => $unit, 'line_total' => $unit * $qty, 'in_stock' => true]);
        if ($list !== null) {
            $line->setAttribute('list_price', $list);
        }

        return $line;
    }

    private function grocery(array $lines): array
    {
        $quote = Mockery::mock(GroceryCheckoutQuoteService::class);
        $summary = ['cart' => null, 'items' => new Collection($lines), 'subtotal' => 0.0, 'item_count' => 0];

        return (new GroceryCartTransformer($quote))->transform($summary);
    }

    private function pharmacy(array $lines): array
    {
        $quote = Mockery::mock(PharmacyCheckoutQuoteService::class);
        $summary = ['cart' => null, 'items' => new Collection($lines), 'subtotal' => 0.0, 'item_count' => 0];

        return (new PharmacyCartTransformer($quote))->transform($summary);
    }

    public function test_saved_is_the_discount_per_unit_times_quantity_across_lines(): void
    {
        $lines = fn (string $c) => [$this->line($c, 3, 80.0, 100.0), $this->line($c, 1, 50.0, 50.0), $this->line($c, 2, 9.5, 12.0)];

        $this->assertSame(65.0, $this->grocery($lines(GroceryCartItem::class))['saved_total']);
        $this->assertSame(65.0, $this->pharmacy($lines(PharmacyCartItem::class))['saved_total']);
    }

    public function test_no_discount_saves_nothing_and_a_price_above_the_shelf_never_goes_negative(): void
    {
        $this->assertSame(0.0, $this->grocery([$this->line(GroceryCartItem::class, 2, 50.0, 50.0)])['saved_total']);
        $this->assertSame(0.0, $this->grocery([$this->line(GroceryCartItem::class, 2, 60.0, 50.0)])['saved_total']);
        $this->assertSame(0.0, $this->grocery([])['saved_total']);
        $this->assertSame(0.0, $this->pharmacy([$this->line(PharmacyCartItem::class, 2, 60.0, 50.0)])['saved_total']);
        $this->assertSame(0.0, $this->pharmacy([])['saved_total']);
    }

    public function test_a_line_without_a_shelf_price_counts_as_no_saving_and_each_line_reports_its_shelf_price(): void
    {
        $out = $this->pharmacy([$this->line(PharmacyCartItem::class, 2, 40.0, null), $this->line(PharmacyCartItem::class, 1, 40.0, 50.0)]);

        $this->assertSame(10.0, $out['saved_total']);
        $this->assertSame([40.0, 50.0], array_column($out['items'], 'list_price'));
    }
}
