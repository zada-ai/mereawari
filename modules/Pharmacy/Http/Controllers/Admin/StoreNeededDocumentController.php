<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Pharmacy\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Pharmacy\Models\PharmacyStoreNeededDocument;

/**
 * @group Pharmacy-Admin-Store-Needed-Documents
 *
 * Configure required document types for store branches in the admin panel.
 */
class StoreNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return PharmacyStoreNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'pharmacy-delivery/admin/store-needed-documents';
    }
}
