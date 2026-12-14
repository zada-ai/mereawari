<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\FoodDelivery\Models\StoreNeededDocument;

/**
 * @group Food-Admin-Store-Needed-Documents
 *
 * Admin CRUD for required document types that store branches must upload.
 */
class StoreNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    /** Eloquent model for store-branch needed document definitions. */
    protected function neededDocumentModel(): string
    {
        return StoreNeededDocument::class;
    }

    /** Inertia page path prefix for store needed-document screens. */
    protected function neededDocumentPagePrefix(): string
    {
        return 'food-delivery/admin/store-needed-documents';
    }
}
