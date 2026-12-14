<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Models\GroceryStoreTag;

/**
 * @group Grocery-Api-Store-Tags
 *
 * Active store tags for customer browse/filter chips.
 */
class GroceryStoreTagController extends Controller
{
    use FormatsGroceryApiResponse;

    public function index(): JsonResponse
    {
        $tags = GroceryStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'image'])
            ->map(fn (GroceryStoreTag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'image_url' => $tag->image_url,
            ])
            ->values()
            ->all();

        return $this->success($tags);
    }
}
