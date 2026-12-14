<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Ecommerce\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Ecommerce\Models\EcommerceStoreOwnerNeededDocument;

/**
 * @group Ecommerce-Admin-Store-Owner-Needed-Documents
 *
 * Configure required document types for store owners in the admin panel.
 */
class StoreOwnerNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return EcommerceStoreOwnerNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'ecommerce/admin/store-owner-needed-documents';
    }
}
