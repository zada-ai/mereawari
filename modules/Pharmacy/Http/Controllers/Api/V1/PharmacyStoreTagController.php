<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyStoreTag;

/**
 * @group Pharmacy-Api-Store-Tags
 *
 * Active store tags for customer browse/filter chips.
 */
class PharmacyStoreTagController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function index(): JsonResponse
    {
        $tags = PharmacyStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'image'])
            ->map(fn (PharmacyStoreTag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'image_url' => $tag->image_url,
            ])
            ->values()
            ->all();

        return $this->success($tags);
    }
}
