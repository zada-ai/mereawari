<?php

namespace Modules\Pharmacy\Services;

use App\Support\BulkImport\FlatProductImportAdapter;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Service-BulkImport
 *
 * Bulk create/update of one branch's medicines and health products from a file, one row per product, matched by SKU.
 * Same field rules as the single-product form, plus the pharmacy fields (generic name, manufacturer, strength, dosage
 * form, pack size, prescription required). The shared behaviour lives in FlatProductImportAdapter.
 */
class PharmacyProductImportAdapter extends FlatProductImportAdapter
{
    private const TEXT_EXTRAS = ['generic_name', 'manufacturer', 'strength', 'dosage_form', 'pack_size'];

    public function __construct(PharmacyStore $store)
    {
        parent::__construct($store);
    }

    protected function productModel(): string
    {
        return PharmacyProduct::class;
    }

    protected function categoryModel(): string
    {
        return PharmacyCategory::class;
    }

    protected function storeColumn(): string
    {
        return 'pharmacy_store_id';
    }

    protected function categoryColumn(): string
    {
        return 'pharmacy_category_id';
    }

    public function imageDirectory(): string
    {
        return 'uploads/pharmacy/products';
    }

    protected function units(): array
    {
        return PharmacyProduct::UNITS;
    }

    protected function boolColumns(): array
    {
        return ['requires_prescription', 'is_returnable', 'is_available', 'active'];
    }

    protected function clearableColumns(): array
    {
        return ['description', 'discount_price', 'image_url', ...self::TEXT_EXTRAS];
    }

    protected function newDefaults(): array
    {
        return parent::newDefaults() + ['requires_prescription' => false];
    }

    protected function extraRules(string $req): array
    {
        return array_fill_keys(self::TEXT_EXTRAS, 'sometimes|string|max:255');
    }

    public function columns(): array
    {
        return [
            ['name' => 'sku', 'required' => true, 'type' => 'text', 'description' => 'Your unique product code in this branch. Used to match existing products.', 'example' => 'PARA-500'],
            ['name' => 'name', 'required' => true, 'type' => 'text', 'description' => 'Product name shown to customers (255 characters at most).', 'example' => 'Paracetamol 500 mg'],
            ['name' => 'category', 'required' => true, 'type' => 'text', 'description' => 'Category name. Created automatically in this branch if it does not exist yet.', 'example' => 'Pain relief'],
            ['name' => 'description', 'required' => false, 'type' => 'text', 'description' => 'Optional details. Type none to clear it.', 'example' => 'For fever and mild pain'],
            ['name' => 'generic_name', 'required' => false, 'type' => 'text', 'description' => 'Active ingredient. Type none to clear it.', 'example' => 'Paracetamol'],
            ['name' => 'manufacturer', 'required' => false, 'type' => 'text', 'description' => 'Maker or marketer. Type none to clear it.', 'example' => 'Acme Pharma'],
            ['name' => 'strength', 'required' => false, 'type' => 'text', 'description' => 'Dose strength. Type none to clear it.', 'example' => '500 mg'],
            ['name' => 'dosage_form', 'required' => false, 'type' => 'text', 'description' => 'Tablet, syrup, cream and so on. Type none to clear it.', 'example' => 'Tablet'],
            ['name' => 'pack_size', 'required' => false, 'type' => 'text', 'description' => 'What one pack holds. Type none to clear it.', 'example' => '15 tablets'],
            ['name' => 'unit_of_measure', 'required' => true, 'type' => 'list', 'allowed' => PharmacyProduct::UNITS, 'description' => 'How the product is sold.', 'example' => 'strip'],
            ['name' => 'unit_value', 'required' => true, 'type' => 'number', 'description' => 'Quantity in that unit, above 0 (1 with strip means one strip).', 'example' => 1],
            ['name' => 'price', 'required' => true, 'type' => 'number', 'description' => 'Selling price, 0 or more.', 'example' => 30],
            ['name' => 'discount_price', 'required' => false, 'type' => 'number', 'description' => 'Offer price, must be lower than price. Type none to remove the discount.', 'example' => 27],
            ['name' => 'stock_qty', 'required' => true, 'type' => 'whole number', 'description' => 'Units in stock, 0 or more.', 'example' => 100],
            ['name' => 'requires_prescription', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Needs a prescription to buy? New products default to no.', 'example' => 'no'],
            ['name' => 'is_returnable', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Can customers return it? New products default to no.', 'example' => 'no'],
            ['name' => 'is_available', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Shown as in stock to buy? New products default to yes.', 'example' => 'yes'],
            ['name' => 'active', 'required' => false, 'type' => 'yes/no', 'allowed' => ['yes', 'no'], 'description' => 'Listed in the store at all? New products default to yes.', 'example' => 'yes'],
            ['name' => 'sort_order', 'required' => false, 'type' => 'whole number', 'description' => 'Position in the category, lowest first. Default 0.', 'example' => 0],
            ['name' => 'image_url', 'required' => false, 'type' => 'link', 'description' => 'Optional link to a JPG, PNG, WebP or GIF picture (2 MB at most). It is downloaded when you import. Leave blank to keep the current picture; type none to remove it.', 'example' => ''],
            ['name' => 'image_file', 'required' => false, 'type' => 'text', 'description' => 'Name of a picture inside the ZIP of pictures uploaded with this file (for example rice.jpg). Leave blank to use the picture named exactly like the SKU (RICE-5KG.jpg), if there is one.', 'example' => ''],
        ];
    }
}
