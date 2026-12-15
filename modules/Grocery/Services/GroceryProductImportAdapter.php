<?php

namespace Modules\Grocery\Services;

use App\Support\BulkImport\FlatProductImportAdapter;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Service-BulkImport
 *
 * Bulk create/update of one branch's products from a file, one row per product, matched by SKU. Same field rules as
 * the single-product form; the shared behaviour lives in FlatProductImportAdapter.
 */
class GroceryProductImportAdapter extends FlatProductImportAdapter
{
    public function __construct(GroceryStore $store)
    {
        parent::__construct($store);
    }

    protected function productModel(): string
    {
        return GroceryProduct::class;
    }

    protected function categoryModel(): string
    {
        return GroceryCategory::class;
    }

    protected function storeColumn(): string
    {
        return 'grocery_store_id';
    }

    protected function categoryColumn(): string
    {
        return 'grocery_category_id';
    }

    public function imageDirectory(): string
    {
        return 'uploads/grocery/products';
    }

    protected function units(): array
    {
        return GroceryProduct::UNITS;
    }

    public function columns(): array
    {
        return [
            ['name' => 'sku', 'required' => true, 'type' => 'text', 'description' => 'Your unique product code in this branch. Used to match existing products.', 'example' => 'RICE-5KG'],
            ['name' => 'name', 'required' => true, 'type' => 'text', 'description' => 'Product name shown to customers (255 characters at most).', 'example' => 'Basmati Rice 5 kg'],
            ['name' => 'category', 'required' => true, 'type' => 'text', 'description' => 'Category name. Created automatically in this branch if it does not exist yet.', 'example' => 'Rice & Grains'],
            ['name' => 'description', 'required' => false, 'type' => 'text', 'description' => 'Optional details. Type none to clear it.', 'example' => 'Aged long grain rice'],
            ['name' => 'unit_of_measure', 'required' => true, 'type' => 'list', 'allowed' => GroceryProduct::UNITS, 'description' => 'How the product is sold.', 'example' => 'kg'],
            ['name' => 'unit_value', 'required' => true, 'type' => 'number', 'description' => 'Quantity in that unit, above 0 (5 with kg means 5 kg).', 'example' => 5],
            ['name' => 'price', 'required' => true, 'type' => 'number', 'description' => 'Selling price, 0 or more.', 'example' => 450],
            ['name' => 'discount_price', 'required' => false, 'type' => 'number', 'description' => 'Offer price, must be lower than price. Type none to remove the discount.', 'example' => 420],
            ['name' => 'stock_qty', 'required' => true, 'type' => 'whole number', 'description' => 'Units in stock, 0 or more.', 'example' => 40],
            ['name' => 'is_returnable', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Can customers return it? New products default to no.', 'example' => 'no'],
            ['name' => 'is_available', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Shown as in stock to buy? New products default to yes.', 'example' => 'yes'],
            ['name' => 'active', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Listed in the store at all? New products default to yes.', 'example' => 'yes'],
            ['name' => 'sort_order', 'required' => false, 'type' => 'whole number', 'description' => 'Position in the category, lowest first. Default 0.', 'example' => 0],
            ['name' => 'image_url', 'required' => false, 'type' => 'link', 'description' => 'Optional link to a JPG, PNG, WebP or GIF picture (2 MB at most). It is downloaded when you import. Leave blank to keep the current picture; type none to remove it.', 'example' => ''],
            ['name' => 'image_file', 'required' => false, 'type' => 'text', 'description' => 'Name of a picture inside the ZIP of pictures uploaded with this file (for example rice.jpg). Leave blank to use the picture named exactly like the SKU (RICE-5KG.jpg), if there is one.', 'example' => ''],
        ];
    }
}
