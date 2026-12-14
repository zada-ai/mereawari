<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Grocery\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Grocery\Models\GroceryStoreNeededDocument;

/**
 * @group Grocery-Admin-Store-Needed-Documents
 *
 * Configure required document types for store branches in the admin panel.
 */
class StoreNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return GroceryStoreNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'grocery-delivery/admin/store-needed-documents';
    }
}
