<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Grocery\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Grocery\Models\GroceryStoreOwnerNeededDocument;

/**
 * @group Grocery-Admin-Store-Owner-Needed-Documents
 *
 * Configure required document types for store owners in the admin panel.
 */
class StoreOwnerNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return GroceryStoreOwnerNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'grocery-delivery/admin/store-owner-needed-documents';
    }
}
