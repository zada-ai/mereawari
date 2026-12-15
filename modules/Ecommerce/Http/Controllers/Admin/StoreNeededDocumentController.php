<?php

namespace Modules\Ecommerce\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Ecommerce\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Ecommerce\Models\EcommerceStoreNeededDocument;

/**
 * @group Ecommerce-Admin-Store-Needed-Documents
 *
 * Configure required document types for store branches in the admin panel.
 */
class StoreNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return EcommerceStoreNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'ecommerce/admin/store-needed-documents';
    }
}
