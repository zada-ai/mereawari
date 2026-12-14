<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\Pharmacy\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\Pharmacy\Models\PharmacyStoreOwnerNeededDocument;

/**
 * @group Pharmacy-Admin-Store-Owner-Needed-Documents
 *
 * Configure required document types for store owners in the admin panel.
 */
class StoreOwnerNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    protected function neededDocumentModel(): string
    {
        return PharmacyStoreOwnerNeededDocument::class;
    }

    protected function neededDocumentPagePrefix(): string
    {
        return 'pharmacy-delivery/admin/store-owner-needed-documents';
    }
}
