<?php

namespace Tests\Feature\Ecommerce;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceCartItem;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;

class CartServiceTest extends EcommerceTestCase
{
    private EcommerceCartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cart = app(EcommerceCartService::class);
    }

    private function customer(string $name = 'Cara'): User
    {
        return User::query()->findOrFail(DB::table('users')->insertGetId(['name' => $name]));
    }

    private function variant(string $sku): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->where('sku', 'like', "%{$sku}%")->firstOrFail();
    }

    private function shop(string $name = 'Shop', array $sellerOverrides = [], float $price = 100, array $stocks = ['One' => 10]): array
    {
        $seller = $this->makeSeller($name, self::ZONE_A, $sellerOverrides);
        $product = $this->liveProduct($seller, $this->makeCategory($name.' cat')->id, $name.' Tee', $price, $stocks);

        return [$seller, $product];
    }

    public function test_adding_creates_a_line_and_adding_again_raises_the_quantity(): void
    {
        [, $product] = $this->shop();
        $user = $this->customer();
        $variant = $product->variants->first();

        $first = $this->cart->addItem($user, $variant->id, 2, self::ZONE_A);
        $this->assertSame(2, $first['item_count']);
        $this->assertSame(1, $first['line_count']);

        $second = $this->cart->addItem($user, $variant->id, 3, self::ZONE_A);
        $this->assertSame(5, $second['item_count']);
        $this->assertSame(1, $second['line_count'], 'same variant merges into one line');
        $this->assertSame(500.0, $second['items_total']);
    }

    public function test_adding_more_than_is_available_is_refused_with_the_remaining_count(): void
    {
        [, $product] = $this->shop(stocks: ['One' => 3]);
        $user = $this->customer();
        $variant = $product->variants->first();
        $this->cart->addItem($user, $variant->id, 2, self::ZONE_A);

        try {
            $this->cart->addItem($user, $variant->id, 2, self::ZONE_A); // 2 + 2 > 3
            $this->fail('oversold');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Only 3 left', $e->errors()['quantity'][0]);
        }
        $this->assertSame(2, $this->cart->summary($user, self::ZONE_A)['item_count'], 'the failed add changed nothing');
    }

    public function test_held_units_are_not_available(): void
    {
        [, $product] = $this->shop(stocks: ['One' => 5]);
        $variant = $product->variants->first();
        $variant->update(['reserved_qty' => 4]);

        $this->expectException(ValidationException::class);
        $this->cart->addItem($this->customer(), $variant->id, 2, self::ZONE_A);
    }

    public function test_out_of_stock_inactive_and_hidden_items_cannot_be_added(): void
    {
        [, $soldOut] = $this->shop('A', stocks: ['One' => 0]);
        [, $off] = $this->shop('B');
        $off->variants()->update(['is_active' => false]);
        [, $hidden] = $this->shop('C');
        $hidden->update(['status' => 'hidden']);
        $user = $this->customer();

        foreach ([$soldOut, $off, $hidden] as $product) {
            try {
                $this->cart->addItem($user, $product->variants()->first()->id, 1, self::ZONE_A);
                $this->fail("{$product->name} was added");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame(0, $this->cart->summary($user, self::ZONE_A)['line_count']);
    }

    public function test_sellers_outside_the_zone_or_closed_or_unapproved_refuse_the_add(): void
    {
        $cat = $this->makeCategory();
        $far = $this->makeSeller('Far', self::ZONE_B);
        $closed = $this->makeSeller('Closed', self::ZONE_A, ['is_open' => false]);
        $pending = $this->makeSeller('Pending', self::ZONE_A, ['approve' => false]);
        $user = $this->customer();

        foreach ([$far, $closed, $pending] as $seller) {
            $product = $this->liveProduct($seller, $cat->id, $seller->name.' Item');
            $this->thrown(
                fn () => $this->cart->addItem($user, $product->variants->first()->id, 1, self::ZONE_A),
                ValidationException::class,
                $seller->name
            );
        }
        $this->thrown(fn () => $this->cart->addItem($user, $this->shop('Ok')[1]->variants->first()->id, 1, null), ValidationException::class, 'no zone at all');
    }

    public function test_unknown_variants_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->cart->addItem($this->customer(), 999999, 1, self::ZONE_A);
    }

    public function test_the_cart_holds_several_sellers_grouped_with_their_own_totals(): void
    {
        [$a, $pa] = $this->shop('A', price: 100);
        [$b, $pb] = $this->shop('B', price: 250);
        $user = $this->customer();
        $this->cart->addItem($user, $pa->variants->first()->id, 2, self::ZONE_A);
        $summary = $this->cart->addItem($user, $pb->variants->first()->id, 1, self::ZONE_A);

        $this->assertCount(2, $summary['groups']);
        $totals = collect($summary['groups'])->mapWithKeys(fn ($g) => [$g['seller']['name'] => $g['items_total']]);
        $this->assertSame(['A' => 200.0, 'B' => 250.0], $totals->all());
        $this->assertSame(450.0, $summary['items_total']);
        $this->assertTrue($summary['checkout_ready']);
        $this->assertFalse($summary['has_issues']);
    }

    public function test_quantity_update_remove_and_clear_only_touch_the_customers_own_lines(): void
    {
        [, $product] = $this->shop(stocks: ['One' => 10]);
        $cara = $this->customer('Cara');
        $dan = $this->customer('Dan');
        $this->cart->addItem($cara, $product->variants->first()->id, 1, self::ZONE_A);
        $this->cart->addItem($dan, $product->variants->first()->id, 1, self::ZONE_A);
        $caraLine = EcommerceCartItem::query()->whereHas('cart', fn ($q) => $q->where('user_id', $cara->id))->first();

        $updated = $this->cart->setQuantity($cara, $caraLine->id, 4, self::ZONE_A);
        $this->assertSame(4, $updated['item_count']);

        $this->thrown(fn () => $this->cart->setQuantity($dan, $caraLine->id, 1, self::ZONE_A), \Illuminate\Database\Eloquent\ModelNotFoundException::class, "Dan edits Cara's line");
        $this->thrown(fn () => $this->cart->remove($dan, $caraLine->id, self::ZONE_A), \Illuminate\Database\Eloquent\ModelNotFoundException::class, "Dan removes Cara's line");
        $this->assertSame(4, $this->cart->summary($cara, self::ZONE_A)['item_count']);

        $this->cart->clear($dan, self::ZONE_A);
        $this->assertSame(4, $this->cart->summary($cara, self::ZONE_A)['item_count'], "Dan's clear leaves Cara's cart");

        $this->assertSame(0, $this->cart->remove($cara, $caraLine->id, self::ZONE_A)['line_count']);
    }

    public function test_raising_a_quantity_past_stock_is_refused_and_lowering_is_fine(): void
    {
        [, $product] = $this->shop(stocks: ['One' => 3]);
        $user = $this->customer();
        $this->cart->addItem($user, $product->variants->first()->id, 1, self::ZONE_A);
        $line = EcommerceCartItem::query()->firstOrFail();

        $this->thrown(fn () => $this->cart->setQuantity($user, $line->id, 4, self::ZONE_A), ValidationException::class, 'past stock');
        $this->assertSame(3, $this->cart->setQuantity($user, $line->id, 3, self::ZONE_A)['item_count']);
        $this->assertSame(1, $this->cart->setQuantity($user, $line->id, 1, self::ZONE_A)['item_count']);
    }

    public function test_the_cart_is_capped_at_fifty_lines(): void
    {
        $seller = $this->makeSeller('Big', self::ZONE_A);
        $cat = $this->makeCategory();
        $user = $this->customer();
        $ids = [];
        foreach (range(1, EcommerceCartService::MAX_LINES + 1) as $i) {
            $ids[] = $this->liveProduct($seller, $cat->id, "Item {$i}")->variants->first()->id;
        }

        foreach (array_slice($ids, 0, EcommerceCartService::MAX_LINES) as $id) {
            $this->cart->addItem($user, $id, 1, self::ZONE_A);
        }
        $this->thrown(fn () => $this->cart->addItem($user, end($ids), 1, self::ZONE_A), ValidationException::class, 'line 51');
        // Raising an existing line is still allowed at the cap.
        $this->assertSame(EcommerceCartService::MAX_LINES + 1, $this->cart->addItem($user, $ids[0], 1, self::ZONE_A)['item_count']);
    }

    // ---------------------------------------------------------------- live status of lines

    public function test_a_line_reports_when_stock_drops_below_the_quantity_or_runs_out(): void
    {
        [, $product] = $this->shop(stocks: ['One' => 10]);
        $variant = $product->variants->first();
        $user = $this->customer();
        $this->cart->addItem($user, $variant->id, 5, self::ZONE_A);

        $variant->update(['stock_qty' => 3]);
        $line = $this->cart->summary($user, self::ZONE_A)['groups'][0]['items'][0];
        $this->assertSame('insufficient_stock', $line['status']);
        $this->assertSame(3, $line['available_qty']);

        $variant->update(['stock_qty' => 0]);
        $summary = $this->cart->summary($user, self::ZONE_A);
        $this->assertSame('out_of_stock', $summary['groups'][0]['items'][0]['status']);
        $this->assertFalse($summary['checkout_ready']);
        $this->assertTrue($summary['has_issues']);
        $this->assertSame(0.0, $summary['payable_items_total'], 'unavailable lines are not payable');
        $this->assertSame(500.0, $summary['items_total']);
    }

    public function test_a_line_reports_when_the_seller_closes_or_the_item_is_pulled_or_deleted(): void
    {
        [$seller, $product] = $this->shop();
        $variant = $product->variants->first();
        $user = $this->customer();
        $this->cart->addItem($user, $variant->id, 1, self::ZONE_A);
        $status = fn () => $this->cart->summary($user, self::ZONE_A)['groups'][0]['items'][0]['status'];

        $seller->update(['is_open' => false]);
        $this->assertSame('seller_closed', $status());
        $seller->update(['is_open' => true, 'zone_id' => null]);
        $this->assertSame('seller_unavailable', $status(), 'seller no longer serves the zone');
        $seller->update(['zone_id' => self::ZONE_A]);
        $this->assertSame('ok', $status());

        $product->update(['status' => 'hidden']);
        $this->assertSame('unavailable', $status());
        $product->update(['status' => 'active']);

        app(\Modules\Ecommerce\Services\EcommerceProductService::class)->delete($product);
        $line = $this->cart->summary($user, self::ZONE_A)['groups'][0]['items'][0];
        $this->assertSame('unavailable', $line['status'], 'a deleted product stays in the cart as unavailable, not vanished');
        $this->assertSame(0, $line['available_qty']);
    }

    public function test_a_different_customer_zone_marks_the_line_unavailable_instead_of_dropping_it(): void
    {
        [, $product] = $this->shop();
        $user = $this->customer();
        $this->cart->addItem($user, $product->variants->first()->id, 1, self::ZONE_A);

        $line = $this->cart->summary($user, self::ZONE_B)['groups'][0]['items'][0];
        $this->assertSame('seller_unavailable', $line['status']);
        $this->assertSame('seller_unavailable', $this->cart->summary($user, null)['groups'][0]['items'][0]['status']);
    }

    public function test_price_changes_are_flagged_and_refresh_accepts_them(): void
    {
        [, $product] = $this->shop(price: 100);
        $variant = $product->variants->first();
        $user = $this->customer();
        $this->cart->addItem($user, $variant->id, 2, self::ZONE_A);

        $variant->update(['price' => 120]);
        $summary = $this->cart->summary($user, self::ZONE_A);
        $line = $summary['groups'][0]['items'][0];
        $this->assertTrue($line['price_changed']);
        $this->assertSame(100.0, $line['price_snapshot']);
        $this->assertSame(120.0, $line['unit_price'], 'the cart always shows the live price');
        $this->assertSame(240.0, $summary['items_total']);

        $line = $this->cart->refreshPrices($user, self::ZONE_A)['groups'][0]['items'][0];
        $this->assertFalse($line['price_changed']);
        $this->assertSame(120.0, $line['price_snapshot']);
    }

    public function test_adding_or_changing_a_line_resets_its_price_snapshot(): void
    {
        [, $product] = $this->shop(price: 100);
        $variant = $product->variants->first();
        $user = $this->customer();
        $this->cart->addItem($user, $variant->id, 1, self::ZONE_A);
        $variant->update(['price' => 130]);

        $line = $this->cart->addItem($user, $variant->id, 1, self::ZONE_A)['groups'][0]['items'][0];
        $this->assertFalse($line['price_changed'], 'the customer just looked at the product page at the new price');
        $this->assertSame(2, $line['quantity']);
    }

    public function test_variant_image_is_preferred_over_the_product_image(): void
    {
        [, $product] = $this->shop();
        $variant = $product->variants->first();
        $product->images()->create(['path' => 'cover.png', 'sort_order' => 1]);
        $product->images()->create(['path' => 'variant.png', 'sort_order' => 2, 'ecommerce_product_variant_id' => $variant->id]);
        $product->update(['image' => 'cover.png']);
        $user = $this->customer();

        $line = $this->cart->addItem($user, $variant->id, 1, self::ZONE_A)['groups'][0]['items'][0];
        $this->assertStringEndsWith('variant.png', $line['image_url']);
    }

    public function test_an_empty_cart_is_not_checkout_ready(): void
    {
        $summary = $this->cart->summary($this->customer(), self::ZONE_A);
        $this->assertSame([], $summary['groups']);
        $this->assertFalse($summary['checkout_ready']);
        $this->assertSame(0.0, $summary['items_total']);
    }

    /** Local helper: assert a callable throws the given exception class. */
    private function thrown(callable $fn, string $class, string $message = ''): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $message);

            return;
        }
        $this->fail("Expected {$class}. {$message}");
    }
}
