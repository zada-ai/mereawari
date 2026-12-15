<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Modules\FoodDelivery\Http\Controllers\Admin\Concerns\ManagesNeededDocuments;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

/**
 * @group Food-Admin-Store-Owner-Needed-Documents
 *
 * Configure required document types for store owners in the admin panel.
 */
class StoreOwnerNeededDocumentController extends Controller
{
    use ManagesNeededDocuments;

    /** Eloquent model class for store-owner needed document definitions. */
    protected function neededDocumentModel(): string
    {
        return StoreOwnerNeededDocument::class;
    }

    /** Inertia page path prefix for needed-document CRUD screens. */
    protected function neededDocumentPagePrefix(): string
    {
        return 'food-delivery/admin/store-owner-needed-documents';
    }
}
