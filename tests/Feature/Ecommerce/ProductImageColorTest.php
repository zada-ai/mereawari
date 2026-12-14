<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Services\EcommerceProductService;

/**
 * A product photo can say which colour it shows. The customer apps and website use that to show the chosen colour's
 * photos, so the server must keep the value honest (only a real colour of the product) and send it to customers.
 */
class ProductImageColorTest extends EcommerceTestCase
{
    private EcommerceProductService $products;

    private $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->fakeZones();
        $this->products = app(EcommerceProductService::class);
        $store = $this->makeSeller('Shop', self::ZONE_A);
        $category = $this->makeCategory();
        $payload = $this->productPayload($category->id);
        $this->product = $this->products->save($store, $this->products->validate($payload, $store));
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('p.jpg', 40, 40);
    }

    public function test_a_photo_keeps_the_colour_it_was_uploaded_with_and_customers_see_it(): void
    {
        $red = $this->products->addImage($this->product, $this->photo(), null, 'Red');
        $shared = $this->products->addImage($this->product, $this->photo());

        $this->assertSame('Red', $red->fresh()->color_value);
        $this->assertNull($shared->fresh()->color_value);

        $presented = app(\Modules\Ecommerce\Services\EcommerceDiscoveryService::class)->product($this->product->id, self::ZONE_A);
        $colors = collect($presented['images'])->pluck('color', 'id')->all();
        $this->assertSame('Red', $colors[$red->id]);
        $this->assertNull($colors[$shared->id]);
    }

    public function test_the_colour_match_ignores_case_and_is_stored_as_the_products_own_spelling(): void
    {
        $image = $this->products->addImage($this->product, $this->photo(), null, '  blue ');

        $this->assertSame('Blue', $image->fresh()->color_value);
    }

    public function test_a_colour_the_product_does_not_have_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->products->addImage($this->product, $this->photo(), null, 'Green');
    }

    public function test_a_size_is_not_accepted_as_a_colour(): void
    {
        $this->expectException(ValidationException::class);
        $this->products->addImage($this->product, $this->photo(), null, 'M');
    }

    public function test_an_existing_photo_can_be_retagged_or_set_back_to_every_colour(): void
    {
        $image = $this->products->addImage($this->product, $this->photo());

        $this->assertSame('Blue', $this->products->setImageColor($this->product, $image->id, 'Blue')->color_value);
        $this->assertNull($this->products->setImageColor($this->product, $image->id, '')->color_value);
        $this->assertNull($image->fresh()->color_value);
    }

    public function test_a_product_without_a_colour_option_refuses_any_colour(): void
    {
        $store = $this->makeSeller('Plain', self::ZONE_A);
        $plain = $this->products->save($store, $this->products->validate($this->simplePayload($this->makeCategory('Home')->id, 'MUG-9'), $store));

        $this->expectException(ValidationException::class);
        $this->products->addImage($plain, $this->photo(), null, 'Red');
    }
}
