<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-User-Web-Store-Detail
 *
 * Customer food website restaurant/store detail pages (Inertia) and ID deep-links.
 */
class StoreDetailController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the restaurant detail page by store slug.
     */
    public function show(string $slug): Response
    {
        $store = FoodStore::query()
            ->where('slug', $slug)
            ->where('approve', true)
            ->where('active', true)
            ->firstOrFail();

        return Inertia::render('food-delivery/user-web/restaurants/show', array_merge($this->customerPageProps(), [
            'storeId' => $store->id,
            'storeSlug' => $store->slug,
            'storeName' => $store->name,
        ]));
    }

    /** Redirect to restaurant detail page by numeric store ID (used for banner deep-links). */
    public function showById(int $id): RedirectResponse
    {
        $store = FoodStore::query()
            ->where('id', $id)
            ->where('approve', true)
            ->where('active', true)
            ->firstOrFail();

        return redirect()->route('food-delivery.user-web.restaurants.show', ['slug' => $store->slug]);
    }
}
